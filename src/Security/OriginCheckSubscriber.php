<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Défense en profondeur contre le CSRF avec cookie de session : une requête qui modifie des données
 * et déclare une Origin hors de la liste autorisée est refusée.
 */
final class OriginCheckSubscriber
{
    public function __construct(
        #[Autowire('%env(CORS_ALLOW_ORIGIN)%')]
        private readonly string $allowedOriginPattern,
    ) {
    }

    #[AsEventListener(event: 'kernel.request', priority: 100)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->isMethodSafe() || $request->isMethod('OPTIONS')) {
            return;
        }

        $origin = $request->headers->get('Origin');
        if (null === $origin) {
            return;
        }

        if (1 !== preg_match('#'.str_replace('#', '\#', trim($this->allowedOriginPattern, "'")).'#', $origin)) {
            $event->setResponse(new JsonResponse(
                ['type' => 'about:blank', 'title' => 'Forbidden', 'status' => 403, 'detail' => 'Origine non autorisée.'],
                Response::HTTP_FORBIDDEN,
                ['Content-Type' => 'application/problem+json'],
            ));
        }
    }
}
