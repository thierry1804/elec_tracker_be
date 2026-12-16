<?php

namespace App\Controller;

use App\Billing\PlanPolicy;
use App\Entity\PaymentRequest;
use App\Entity\User;
use App\Mail\BillingNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Abonnement premium : état du compte, consignes de paiement et demande d'activation (validée à la main par un admin). */
final class BillingController
{
    private const MAX_MONTHS = 24;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PlanPolicy $plans,
        private readonly BillingNotifier $notifier,
        #[Autowire('%env(PAYMENT_INSTRUCTIONS)%')]
        private readonly string $instructions,
    ) {
    }

    #[IsGranted('OWNER_ONLY')]
    #[Route('/billing', methods: ['GET'])]
    public function state(#[CurrentUser] User $user): Response
    {
        $requests = $this->em->getRepository(PaymentRequest::class)->findBy(['user' => $user], ['id' => 'DESC'], 10);

        return new JsonResponse($this->plans->summary($user) + [
            'prices' => $this->plans->prices(),
            'instructions' => $this->instructions,
            'methods' => PaymentRequest::METHODS,
            'requests' => array_map(static fn (PaymentRequest $r) => $r->toArray(), $requests),
        ]);
    }

    #[IsGranted('OWNER_ONLY')]
    #[Route('/billing/requests', methods: ['POST'])]
    public function request(Request $request, #[CurrentUser] User $user): Response
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->problem(422, 'invalid_body', 'Corps JSON attendu.');
        }
        $months = $data['months'] ?? null;
        if (!\is_int($months) || $months < 1 || $months > self::MAX_MONTHS) {
            return $this->problem(422, 'invalid_months', sprintf('La durée doit être de 1 à %d mois.', self::MAX_MONTHS));
        }
        $method = $data['method'] ?? null;
        if (!\is_string($method) || !\in_array($method, PaymentRequest::METHODS, true)) {
            return $this->problem(422, 'invalid_method', 'Moyen de paiement inconnu.');
        }
        $reference = \is_string($data['reference'] ?? null) ? trim($data['reference']) : '';
        if (1 !== preg_match('/^[A-Za-z0-9._\- ]{4,64}$/', $reference)) {
            return $this->problem(422, 'invalid_reference', 'Indiquez la référence de la transaction (4 à 64 caractères).');
        }
        if (null !== $this->em->getRepository(PaymentRequest::class)->findOneBy(['user' => $user, 'status' => PaymentRequest::PENDING])) {
            return $this->problem(409, 'request_pending', 'Une demande est déjà en attente de validation.');
        }

        $pay = new PaymentRequest($user, $months, $this->plans->priceFor($months), $method, $reference);
        $this->em->persist($pay);
        $this->em->flush();
        $this->notifier->newRequest($pay);

        return new JsonResponse($pay->toArray(), Response::HTTP_CREATED);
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
