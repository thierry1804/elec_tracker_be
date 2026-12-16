<?php

namespace App\Controller;

use App\Account\AccountContext;
use App\Ai\AiKeyCipher;
use App\Ai\AiPricing;
use App\Ai\MeterReaderInterface;
use App\Billing\PlanPolicy;
use App\Ai\MeterReadingFailed;
use App\Entity\AiCall;
use App\Entity\User;
use App\Entity\UserAiConfig;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Lecture de l'index d'un compteur par IA : réglages par utilisateur (clé chiffrée en base), lecture, journal des coûts.
 * La clé n'est jamais renvoyée : seuls ses quatre derniers caractères le sont.
 */
final class AiController
{
    private const FEATURE = 'lecture_index';
    private const KEY_PATTERN = '/^sk-ant-[A-Za-z0-9_\-]{20,250}$/';
    private const MAX_IMAGE_BYTES = 3_000_000;
    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AiKeyCipher $cipher,
        private readonly MeterReaderInterface $reader,
        #[Autowire('%env(int:AI_MAX_CALLS_PER_DAY)%')]
        private readonly int $maxCallsPerDay,
        private readonly PlanPolicy $plans,
        private readonly AccountContext $account,
    ) {
    }

    /** Un opérateur lit l'état IA du propriétaire (activée ou non, clé présente) sans jamais voir la fin de la clé. */
    #[Route('/ai/config', methods: ['GET'])]
    public function config(#[CurrentUser] User $user): Response
    {
        $payload = $this->configPayload($this->account->ownerFor($user));
        if ($this->account->isOperator($user)) {
            $payload['keyHint'] = null;
        }

        return new JsonResponse($payload);
    }

    #[IsGranted('OWNER_ONLY')]
    #[Route('/ai/config', methods: ['PUT'])]
    public function saveConfig(Request $request, #[CurrentUser] User $user): Response
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->problem(422, 'invalid_body', 'Corps JSON attendu.');
        }
        $config = $this->config_($user);

        if (\array_key_exists('model', $data)) {
            if (!\is_string($data['model']) || !AiPricing::isKnown($data['model'])) {
                return $this->problem(422, 'invalid_model', 'Modèle inconnu.');
            }
            $config->setModel($data['model']);
        }

        if (\array_key_exists('apiKey', $data)) {
            if (null === $data['apiKey'] || '' === $data['apiKey']) {
                $config->setKey(null, null);
            } elseif (!\is_string($data['apiKey']) || 1 !== preg_match(self::KEY_PATTERN, trim($data['apiKey']))) {
                return $this->problem(422, 'invalid_key', 'La clé API doit commencer par « sk-ant- » et ne contenir ni espace ni retour à la ligne.');
            } else {
                $key = trim($data['apiKey']);
                $config->setKey($this->cipher->encrypt($key), substr($key, -4));
            }
        }

        if (\array_key_exists('enabled', $data)) {
            if (!\is_bool($data['enabled'])) {
                return $this->problem(422, 'invalid_enabled', '« enabled » doit être un booléen.');
            }
            if ($data['enabled'] && !$config->hasKey()) {
                return $this->problem(422, 'ai_no_key', "Enregistrez d'abord une clé API.");
            }
            $config->setEnabled($data['enabled']);
        }

        $this->em->persist($config);
        $this->em->flush();

        return new JsonResponse($this->configPayload($user));
    }

    #[IsGranted('OWNER_ONLY')]
    #[Route('/ai/usage', methods: ['GET'])]
    public function usage(Request $request, #[CurrentUser] User $user): Response
    {
        $limit = max(1, min(100, $request->query->getInt('limit', 20)));
        $monthStart = new \DateTimeImmutable('first day of this month 00:00:00', new \DateTimeZone('UTC'));

        $totals = fn (?\DateTimeImmutable $since) => $this->totals($user, $since);

        $calls = $this->em->getRepository(AiCall::class)->findBy(['user' => $user], ['id' => 'DESC'], $limit);

        return new JsonResponse([
            'totals' => ['all' => $totals(null), 'month' => $totals($monthStart)],
            'calls' => array_map(static fn (AiCall $c) => $c->toArray(), $calls),
        ]);
    }

    #[Route('/ai/meter-reading', methods: ['POST'])]
    public function reading(Request $request, #[CurrentUser] User $user): Response
    {
        // Lecture imputée au propriétaire : sa clé, son quota mensuel, son plafond journalier, son journal.
        $user = $this->account->ownerFor($user);
        $config = $this->em->getRepository(UserAiConfig::class)->findOneBy(['user' => $user]);
        if (null === $config || !$config->isEnabled()) {
            return $this->problem(403, 'ai_disabled', "La lecture par IA est désactivée dans les paramètres.");
        }
        if (!$config->hasKey()) {
            return $this->problem(409, 'ai_no_key', "Aucune clé API enregistrée.");
        }

        $data = json_decode($request->getContent(), true);
        $b64 = \is_array($data) ? ($data['image'] ?? null) : null;
        if (!\is_string($b64) || '' === $b64) {
            return $this->problem(422, 'invalid_image', 'Le champ « image » (base64) est obligatoire.');
        }
        $bytes = base64_decode($b64, true);
        if (false === $bytes || '' === $bytes || \strlen($bytes) > self::MAX_IMAGE_BYTES) {
            return $this->problem(422, 'invalid_image', "Image illisible ou trop volumineuse (3 Mo maximum).");
        }
        $info = @getimagesizefromstring($bytes);
        if (false === $info || !\in_array($info['mime'], self::IMAGE_TYPES, true) || $info[0] < 16 || $info[1] < 16 || $info[0] > 8000 || $info[1] > 8000) {
            return $this->problem(422, 'invalid_image', 'Format d\'image non pris en charge (JPEG, PNG ou WebP).');
        }
        $previous = \is_array($data) && isset($data['previousIndex']) && is_numeric($data['previousIndex']) ? (float) $data['previousIndex'] : null;

        $monthly = $this->plans->limits($user)['aiPerMonth'];
        if (null !== $monthly && $this->plans->aiCallsThisMonth($user) >= $monthly) {
            return $this->problem(402, 'ai_quota', sprintf('Vos %d lectures gratuites du mois sont utilisées. Passez au premium pour des lectures illimitées.', $monthly));
        }
        if ($this->callsToday($user) >= $this->maxCallsPerDay) {
            return $this->problem(429, 'daily_limit', sprintf('Limite de %d lectures par jour atteinte.', $this->maxCallsPerDay));
        }

        try {
            $apiKey = $this->cipher->decrypt((string) $config->getKeyEncrypted());
        } catch (\RuntimeException) {
            return $this->problem(409, 'ai_key_unreadable', 'La clé enregistrée est illisible : saisissez-la à nouveau dans les paramètres.');
        }

        $model = $config->getModel();
        $call = new AiCall($user, self::FEATURE, $model);
        $started = hrtime(true);
        try {
            $result = $this->reader->read($apiKey, $model, base64_encode($bytes), $info['mime'], $previous);
        } catch (MeterReadingFailed $e) {
            $cost = AiPricing::cost($model, $e->inputTokens, $e->outputTokens);
            $this->em->persist($call->failed($e->errorCode, $e->inputTokens, $e->outputTokens, $cost, $this->ms($started)));
            $this->em->flush();

            return new JsonResponse(
                [
                    'type' => 'about:blank', 'title' => 'Lecture impossible', 'status' => $this->statusFor($e->errorCode),
                    'detail' => $e->getMessage(), 'code' => $e->errorCode, 'callId' => $call->getId(),
                    'usage' => ['inputTokens' => $e->inputTokens, 'outputTokens' => $e->outputTokens, 'costUsd' => $cost, 'model' => $model],
                ],
                $this->statusFor($e->errorCode),
                ['Content-Type' => 'application/problem+json'],
            );
        }

        $cost = AiPricing::cost($result->model, $result->inputTokens, $result->outputTokens);
        $this->em->persist($call->succeeded($result->inputTokens, $result->outputTokens, $cost, $result->candidates[0]['value'] ?? null, $result->messageId, $this->ms($started)));
        $this->em->flush();

        return new JsonResponse([
            'candidates' => $result->candidates,
            'callId' => $call->getId(),
            'usage' => ['inputTokens' => $result->inputTokens, 'outputTokens' => $result->outputTokens, 'costUsd' => $cost, 'model' => $result->model],
        ]);
    }

    private function config_(User $user): UserAiConfig
    {
        return $this->em->getRepository(UserAiConfig::class)->findOneBy(['user' => $user]) ?? new UserAiConfig($user);
    }

    /** @return array<string, mixed> */
    private function configPayload(User $user): array
    {
        $c = $this->em->getRepository(UserAiConfig::class)->findOneBy(['user' => $user]);

        return [
            'enabled' => $c?->isEnabled() ?? false,
            'hasKey' => $c?->hasKey() ?? false,
            'keyHint' => null !== $c?->getKeyHint() ? '…'.$c->getKeyHint() : null,
            'model' => $c?->getModel() ?? AiPricing::DEFAULT_MODEL,
            'models' => array_map(
                static fn (string $id, array $m) => ['id' => $id, 'label' => $m['label'], 'inputPerMTok' => $m['input'], 'outputPerMTok' => $m['output']],
                array_keys(AiPricing::MODELS),
                array_values(AiPricing::MODELS),
            ),
            'dailyLimit' => $this->maxCallsPerDay,
            'usedToday' => $this->callsToday($user),
            'monthlyLimit' => $this->plans->limits($user)['aiPerMonth'],
            'usedThisMonth' => $this->plans->aiCallsThisMonth($user),
        ];
    }

    private function callsToday(User $user): int
    {
        $start = new \DateTimeImmutable('today 00:00:00', new \DateTimeZone('UTC'));

        return (int) $this->em->createQuery('SELECT COUNT(c.id) FROM '.AiCall::class.' c WHERE c.user = :u AND c.createdAt >= :s')
            ->setParameters(['u' => $user, 's' => $start])->getSingleScalarResult();
    }

    /** @return array{calls: int, costUsd: float, inputTokens: int, outputTokens: int} */
    private function totals(User $user, ?\DateTimeImmutable $since): array
    {
        $dql = 'SELECT COUNT(c.id) AS n, COALESCE(SUM(c.costUsd), 0) AS cost, COALESCE(SUM(c.inputTokens), 0) AS tin, COALESCE(SUM(c.outputTokens), 0) AS tout FROM '.AiCall::class.' c WHERE c.user = :u';
        $q = $this->em->createQuery($dql.(null !== $since ? ' AND c.createdAt >= :s' : ''))->setParameter('u', $user);
        if (null !== $since) {
            $q->setParameter('s', $since);
        }
        $row = $q->getSingleResult();

        return ['calls' => (int) $row['n'], 'costUsd' => round((float) $row['cost'], 6), 'inputTokens' => (int) $row['tin'], 'outputTokens' => (int) $row['tout']];
    }

    private function statusFor(string $code): int
    {
        return match ($code) {
            MeterReadingFailed::RATE_LIMITED => Response::HTTP_TOO_MANY_REQUESTS,
            MeterReadingFailed::UNREACHABLE, MeterReadingFailed::PROVIDER_ERROR => Response::HTTP_BAD_GATEWAY,
            default => Response::HTTP_UNPROCESSABLE_ENTITY,
        };
    }

    private function ms(int|float $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }

    private function problem(int $status, string $code, string $detail): JsonResponse
    {
        return new JsonResponse(
            ['type' => 'about:blank', 'title' => Response::$statusTexts[$status] ?? 'Error', 'status' => $status, 'detail' => $detail, 'code' => $code],
            $status,
            ['Content-Type' => 'application/problem+json'],
        );
    }
}
