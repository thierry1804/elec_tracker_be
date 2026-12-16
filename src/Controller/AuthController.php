<?php

namespace App\Controller;

use App\Account\AccountContext;
use App\Auth\GoogleIdTokenVerifierInterface;
use App\Auth\InvalidGoogleToken;
use App\Auth\SessionManager;
use App\Billing\PlanPolicy;
use App\Entity\AccountMember;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AuthController
{
    /** @param list<string> $allowedEmails */
    public function __construct(
        private readonly GoogleIdTokenVerifierInterface $verifier,
        private readonly SessionManager $sessions,
        private readonly EntityManagerInterface $em,
        #[Autowire('%env(csv:ALLOWED_EMAILS)%')]
        private readonly array $allowedEmails,
        #[Autowire('%env(bool:SESSION_COOKIE_SECURE)%')]
        private readonly bool $cookieSecure,
        private readonly PlanPolicy $plans,
        private readonly AccountContext $account,
        #[Autowire('%env(csv:ADMIN_EMAILS)%')]
        private readonly array $adminEmails = [],
        #[Autowire('%env(bool:OPEN_SIGNUP)%')]
        private readonly bool $openSignup = false,
    ) {
    }

    #[Route('/auth/google', methods: ['POST'])]
    public function login(Request $request): Response
    {
        $payload = json_decode($request->getContent(), true);
        $credential = \is_array($payload) ? ($payload['credential'] ?? null) : null;
        if (!\is_string($credential) || '' === $credential) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Le champ "credential" est obligatoire.');
        }

        try {
            $identity = $this->verifier->verify($credential);
        } catch (InvalidGoogleToken) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Jeton Google invalide.');
        }

        $normalize = static fn (array $list) => array_values(array_filter(array_map(static fn (string $e) => mb_strtolower(trim($e)), $list)));
        $allowed = $normalize($this->allowedEmails);
        $isAdmin = \in_array($identity->email, $normalize($this->adminEmails), true);
        $invited = $isAdmin || \in_array($identity->email, $allowed, true);
        // Une invitation d'opérateur ouverte laisse entrer, mais n'offre aucun premium propre.
        if (!$invited && !$this->openSignup && !$this->hasOpenInvitation($identity->email)) {
            return $this->problem(Response::HTTP_FORBIDDEN, "Ce compte n'est pas autorisé.");
        }

        $repo = $this->em->getRepository(User::class);
        $user = $repo->findOneBy(['googleSub' => $identity->sub]);
        $created = false;
        if (null === $user) {
            $created = true;
            if (null !== $repo->findOneBy(['email' => $identity->email])) {
                return $this->problem(Response::HTTP_FORBIDDEN, 'Cet email est déjà associé à un autre compte Google.');
            }
            $user = new User($identity->sub, $identity->email);
            // Un compte invité (liste blanche) garde l'accès complet ; une inscription ouverte démarre en gratuit.
            if ($invited) {
                $user->setPlan(User::PLAN_PREMIUM, null);
            }
            $this->em->persist($user);
        } elseif ($user->getEmail() !== $identity->email) {
            $user->setEmail($identity->email);
        }
        $user->setAdmin($isAdmin);
        $this->em->flush();

        ['token' => $token, 'expiresAt' => $expiresAt] = $this->sessions->create($user);

        $response = new JsonResponse(['email' => $user->getEmail(), 'created' => $created]);
        $response->headers->setCookie($this->cookie($token, $expiresAt));

        return $response;
    }

    #[Route('/auth/me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): Response
    {
        // Opérateur : plan, limites et usage sont ceux du propriétaire dont il saisit les données.
        $owner = $this->account->ownerFor($user);
        $operator = $this->account->isOperator($user);

        return new JsonResponse([
            'email' => $user->getEmail(),
            'isAdmin' => $user->isAdmin(),
            'role' => $operator ? 'operator' : 'owner',
            'ownerEmail' => $operator ? $owner->getEmail() : null,
        ] + $this->plans->summary($owner));
    }

    private function hasOpenInvitation(string $email): bool
    {
        // En attente et non expirée (première connexion), ou déjà acceptée (reconnexion après expiration de la session).
        return (int) $this->em->createQuery('SELECT COUNT(m.id) FROM '.AccountMember::class.' m WHERE m.email = :e AND ((m.status = :pending AND m.expiresAt > :now) OR m.status = :active)')
            ->setParameters(['e' => mb_strtolower($email), 'pending' => AccountMember::PENDING, 'active' => AccountMember::ACTIVE, 'now' => new \DateTimeImmutable()])
            ->getSingleScalarResult() > 0;
    }

    #[Route('/auth/logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        $token = (string) $request->cookies->get(SessionManager::COOKIE, '');
        if ('' !== $token) {
            $this->sessions->destroy($token);
        }

        $response = new Response(null, Response::HTTP_NO_CONTENT);
        $response->headers->setCookie($this->cookie('', new \DateTimeImmutable('-1 day')));

        return $response;
    }

    private function cookie(string $value, \DateTimeImmutable $expires): Cookie
    {
        return Cookie::create(SessionManager::COOKIE, $value, $expires, '/', null, $this->cookieSecure, true, false, Cookie::SAMESITE_LAX);
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse(
            ['type' => 'about:blank', 'title' => Response::$statusTexts[$status] ?? 'Error', 'status' => $status, 'detail' => $detail],
            $status,
            ['Content-Type' => 'application/problem+json'],
        );
    }
}
