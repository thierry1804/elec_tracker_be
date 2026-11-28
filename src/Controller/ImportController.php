<?php

namespace App\Controller;

use App\Entity\User;
use App\Import\ImportRequest;
use App\Import\ImportService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ImportController
{
    #[Route('/import', methods: ['POST'])]
    public function __invoke(
        #[MapRequestPayload(acceptFormat: 'json')] ImportRequest $payload,
        #[CurrentUser] User $user,
        ImportService $service,
    ): Response {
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
