<?php

namespace App\Controller;

use App\Billing\PlanPolicy;
use App\Entity\User;
use App\Import\ImportRequest;
use App\Import\ImportService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ImportController
{
    #[IsGranted('OWNER_ONLY')]
    #[Route('/import', methods: ['POST'])]
    public function __invoke(
        #[MapRequestPayload(acceptFormat: 'json')] ImportRequest $payload,
        #[CurrentUser] User $user,
        ImportService $service,
        PlanPolicy $plans,
    ): Response {
        $left = $plans->compteursLeft($user);
        if (null !== $left) {
            $new = array_diff(array_unique(array_map(static fn ($c) => $c->id, $payload->compteurs)), $plans->compteurIds($user));
            if (\count($new) > $left) {
                return new JsonResponse(
                    ['type' => 'about:blank', 'title' => 'Payment Required', 'status' => 402, 'code' => 'plan_limit',
                        'detail' => sprintf('Le plan gratuit est limité à %d compteur. Passez au premium pour importer tous vos compteurs.', PlanPolicy::FREE_MAX_COMPTEURS)],
                    Response::HTTP_PAYMENT_REQUIRED,
                    ['Content-Type' => 'application/problem+json'],
                );
            }
        }
        $result = $service->import($user, $payload);

        if (array_is_list($result) && [] !== $result) {
            return new JsonResponse(
                ['type' => 'about:blank', 'title' => 'Unprocessable Entity', 'status' => 422, 'detail' => 'Import refusé, rien n\'a été écrit.', 'violations' => $result],
                Response::HTTP_UNPROCESSABLE_ENTITY,
                ['Content-Type' => 'application/problem+json'],
            );
        }

        return new JsonResponse($result);
    }
}
