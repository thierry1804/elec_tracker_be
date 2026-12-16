<?php

namespace App\Controller;

use App\Billing\PlanPolicy;
use App\Entity\AccountMember;
use App\Entity\AiCall;
use App\Entity\Compteur;
use App\Entity\PaymentRequest;
use App\Entity\User;
use App\Mail\BillingNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** API du backoffice (ROLE_ADMIN, voir security.yaml) : comptes, plans, paiements et coûts IA. */
final class AdminController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PlanPolicy $plans,
        private readonly BillingNotifier $notifier,
    ) {
    }

    #[Route('/admin/stats', methods: ['GET'])]
    public function stats(): Response
    {
        $now = new \DateTimeImmutable();
        $monthStart = new \DateTimeImmutable('first day of this month 00:00:00', new \DateTimeZone('UTC'));
        $scalar = fn (string $dql, array $params = []) => $this->em->createQuery($dql)->setParameters($params)->getSingleScalarResult();

        // Un opérateur invité saisit les données d'un autre compte : ce n'est pas un abonné, on le compte à part.
        $notOperator = 'u.id NOT IN (SELECT IDENTITY(op.member) FROM '.AccountMember::class." op WHERE op.status = 'active' AND op.member IS NOT NULL)";
        $users = (int) $scalar('SELECT COUNT(u.id) FROM '.User::class.' u WHERE '.$notOperator);
        $operators = (int) $scalar('SELECT COUNT(m.id) FROM '.AccountMember::class.' m WHERE m.status = :a AND m.member IS NOT NULL', ['a' => AccountMember::ACTIVE]);
        $premium = (int) $scalar('SELECT COUNT(u.id) FROM '.User::class.' u WHERE '.$notOperator.' AND u.plan = :p AND (u.planUntil IS NULL OR u.planUntil > :now)', ['p' => User::PLAN_PREMIUM, 'now' => $now]);
        $ai = $this->em->createQuery('SELECT COUNT(c.id) AS n, COALESCE(SUM(c.costUsd), 0) AS cost FROM '.AiCall::class.' c WHERE c.createdAt >= :s')
            ->setParameter('s', $monthStart)->getSingleResult();

        return new JsonResponse([
            'users' => ['total' => $users, 'premium' => $premium, 'free' => $users - $premium,
                'newThisMonth' => (int) $scalar('SELECT COUNT(u.id) FROM '.User::class.' u WHERE '.$notOperator.' AND u.createdAt >= :s', ['s' => $monthStart]), 'operators' => $operators],
            'compteurs' => (int) $scalar('SELECT COUNT(c.pk) FROM '.Compteur::class.' c'),
            'payments' => [
                'pending' => (int) $scalar('SELECT COUNT(r.id) FROM '.PaymentRequest::class.' r WHERE r.status = :s', ['s' => PaymentRequest::PENDING]),
                'revenueMonthAr' => (int) $scalar('SELECT COALESCE(SUM(r.amountAr), 0) FROM '.PaymentRequest::class.' r WHERE r.status = :s AND r.decidedAt >= :m', ['s' => PaymentRequest::APPROVED, 'm' => $monthStart]),
                'revenueTotalAr' => (int) $scalar('SELECT COALESCE(SUM(r.amountAr), 0) FROM '.PaymentRequest::class.' r WHERE r.status = :s', ['s' => PaymentRequest::APPROVED]),
            ],
            'ai' => ['callsThisMonth' => (int) $ai['n'], 'costUsdThisMonth' => round((float) $ai['cost'], 4)],
        ]);
    }

    #[Route('/admin/users', methods: ['GET'])]
    public function users(Request $request): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $plan = (string) $request->query->get('plan', '');
        $limit = max(1, min(100, $request->query->getInt('limit', 25)));
        $offset = max(0, $request->query->getInt('offset', 0));

        $qb = $this->em->createQueryBuilder()->select('u')->from(User::class, 'u')->orderBy('u.id', 'DESC');
        if ('' !== $q) {
            $qb->andWhere('u.email LIKE :q')->setParameter('q', '%'.addcslashes($q, '%_\\').'%');
        }
        $now = new \DateTimeImmutable();
        if ('premium' === $plan) {
            $qb->andWhere('u.plan = :p AND (u.planUntil IS NULL OR u.planUntil > :now)')->setParameter('p', User::PLAN_PREMIUM)->setParameter('now', $now);
        } elseif ('free' === $plan) {
            $qb->andWhere('u.plan <> :p OR (u.planUntil IS NOT NULL AND u.planUntil <= :now)')->setParameter('p', User::PLAN_PREMIUM)->setParameter('now', $now);
        }
        $total = (int) (clone $qb)->select('COUNT(u.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $items = $qb->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getResult();

        $links = $this->links($items);

        return new JsonResponse(['total' => $total, 'items' => array_map(fn (User $u) => $this->userArray($u, $links[$u->getId()]), $items)]);
    }

    #[Route('/admin/users/{id}', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function user(int $id): Response
    {
        $user = $this->em->find(User::class, $id);
        if (null === $user) {
            return $this->problem(404, 'not_found', 'Compte introuvable.');
        }
        $payments = $this->em->getRepository(PaymentRequest::class)->findBy(['user' => $user], ['id' => 'DESC'], 50);

        return new JsonResponse($this->userArray($user, $this->links([$user])[$user->getId()]) + ['payments' => array_map(static fn (PaymentRequest $r) => $r->toArray(), $payments)]);
    }

    /** Fixe le plan d'un compte : { plan: free|premium, months?: int } (months absent = premium sans échéance). */
    #[Route('/admin/users/{id}/plan', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function setPlan(int $id, Request $request): Response
    {
        $user = $this->em->find(User::class, $id);
        if (null === $user) {
            return $this->problem(404, 'not_found', 'Compte introuvable.');
        }
        $data = json_decode($request->getContent(), true);
        $plan = \is_array($data) ? ($data['plan'] ?? null) : null;
        if (!\in_array($plan, [User::PLAN_FREE, User::PLAN_PREMIUM], true)) {
            return $this->problem(422, 'invalid_plan', 'Plan attendu : free ou premium.');
        }
        $months = $data['months'] ?? null;
        if (null !== $months && (!\is_int($months) || $months < 1 || $months > 120)) {
            return $this->problem(422, 'invalid_months', 'La durée doit être de 1 à 120 mois.');
        }

        if (User::PLAN_FREE === $plan) {
            $user->setPlan(User::PLAN_FREE, null);
        } elseif (null === $months) {
            $user->setPlan(User::PLAN_PREMIUM, null);
        } else {
            $this->plans->extend($user, $months);
        }
        $this->em->flush();

        return new JsonResponse($this->userArray($user, $this->links([$user])[$user->getId()]));
    }

    #[Route('/admin/payments', methods: ['GET'])]
    public function payments(Request $request): Response
    {
        $status = (string) $request->query->get('status', '');
        $limit = max(1, min(200, $request->query->getInt('limit', 50)));
        $criteria = \in_array($status, [PaymentRequest::PENDING, PaymentRequest::APPROVED, PaymentRequest::REJECTED], true) ? ['status' => $status] : [];
        $items = $this->em->getRepository(PaymentRequest::class)->findBy($criteria, ['id' => 'DESC'], $limit);

        return new JsonResponse(['items' => array_map(static fn (PaymentRequest $r) => $r->toArray(true), $items)]);
    }

    /** Valide ou refuse une demande : { approve: bool, note?: string }. Valider active le premium. */
    #[Route('/admin/payments/{id}/decision', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function decide(int $id, Request $request, #[CurrentUser] User $admin): Response
    {
        $pay = $this->em->find(PaymentRequest::class, $id);
        if (null === $pay) {
            return $this->problem(404, 'not_found', 'Demande introuvable.');
        }
        if (!$pay->isPending()) {
            return $this->problem(409, 'already_decided', 'Cette demande a déjà été traitée.');
        }
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data) || !\is_bool($data['approve'] ?? null)) {
            return $this->problem(422, 'invalid_body', '« approve » (booléen) est obligatoire.');
        }
        $note = \is_string($data['note'] ?? null) ? mb_substr(trim($data['note']), 0, 255) : null;

        $this->em->wrapInTransaction(function () use ($pay, $data, $admin, $note): void {
            $pay->decide($data['approve'], $admin->getEmail(), '' === $note ? null : $note);
            if ($data['approve']) {
                $this->plans->extend($pay->getUser(), $pay->getMonths());
            }
        });

        $this->notifier->decided($pay);

        return new JsonResponse($pay->toArray(true));
    }

    /** Coût IA du mois en cours, par compte. */
    #[Route('/admin/ai-usage', methods: ['GET'])]
    public function aiUsage(): Response
    {
        $monthStart = new \DateTimeImmutable('first day of this month 00:00:00', new \DateTimeZone('UTC'));
        $rows = $this->em->createQuery(
            'SELECT u.id AS id, u.email AS email, COUNT(c.id) AS calls, COALESCE(SUM(c.costUsd), 0) AS cost
             FROM '.AiCall::class.' c JOIN c.user u WHERE c.createdAt >= :s GROUP BY u.id, u.email ORDER BY cost DESC'
        )->setParameter('s', $monthStart)->setMaxResults(100)->getResult();

        return new JsonResponse(['items' => array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'email' => $r['email'], 'calls' => (int) $r['calls'], 'costUsd' => round((float) $r['cost'], 4),
        ], $rows)]);
    }

    /** @return array<string, mixed> */
    private function userArray(User $u, array $links = ['operator' => null, 'ownerEmail' => null]): array
    {
        return $links + [
            'id' => $u->getId(),
            'email' => $u->getEmail(),
            'createdAt' => $u->getCreatedAt()->format(\DATE_ATOM),
            'isAdmin' => $u->isAdmin(),
        ] + $this->plans->summary($u);
    }

    /**
     * Liens de partage des comptes donnés, en une requête : `operator` (invité en attente ou actif d'un propriétaire)
     * et `ownerEmail` (propriétaire d'un opérateur actif).
     *
     * @param list<User> $users
     *
     * @return array<int, array{operator: ?array{email: string, status: string}, ownerEmail: ?string}>
     */
    private function links(array $users): array
    {
        $out = [];
        foreach ($users as $u) {
            $out[$u->getId()] = ['operator' => null, 'ownerEmail' => null];
        }
        if ([] === $out) {
            return $out;
        }
        $rows = $this->em->createQuery('SELECT m, o FROM '.AccountMember::class.' m JOIN m.owner o WHERE m.status <> :r AND (o.id IN (:ids) OR IDENTITY(m.member) IN (:ids))')
            ->setParameters(['r' => AccountMember::REVOKED, 'ids' => array_keys($out)])->getResult();
        foreach ($rows as $m) {
            $ownerId = $m->getOwner()->getId();
            if (isset($out[$ownerId])) {
                $out[$ownerId]['operator'] = ['email' => $m->getEmail(), 'status' => $m->getStatus()];
            }
            $memberId = $m->getMember()?->getId();
            if (null !== $memberId && isset($out[$memberId]) && AccountMember::ACTIVE === $m->getStatus()) {
                $out[$memberId]['ownerEmail'] = $m->getOwner()->getEmail();
            }
        }

        return $out;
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
