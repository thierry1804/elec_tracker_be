<?php

namespace App\Security;

use App\Auth\SessionManager;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class SessionAuthenticator extends AbstractAuthenticator
{
    public function __construct(private readonly SessionManager $sessions)
    {
    }

    public function supports(Request $request): ?bool
    {
        if ($request->isMethod('OPTIONS')) {
            return false;
        }

        // Seule route publique : l'échange d'un ID token Google contre une session.
        return !($request->isMethod('POST') && '/auth/google' === $request->getPathInfo());
    }

    public function authenticate(Request $request): Passport
    {
        $token = (string) $request->cookies->get(SessionManager::COOKIE, '');
        if ('' === $token) {
            throw new CustomUserMessageAuthenticationException('Authentification requise.');
        }

        return new SelfValidatingPassport(new UserBadge(
            SessionManager::hash($token),
            fn () => $this->sessions->findUser($token)
                ?? throw new CustomUserMessageAuthenticationException('Authentification requise.'),
        ));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse(
            ['type' => 'about:blank', 'title' => 'Unauthorized', 'status' => 401, 'detail' => 'Authentification requise.'],
            Response::HTTP_UNAUTHORIZED,
            ['Content-Type' => 'application/problem+json'],
        );
    }
}
