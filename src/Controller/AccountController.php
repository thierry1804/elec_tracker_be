<?php

namespace App\Controller;

use App\Account\AccountContext;
use App\Auth\SessionManager;
use App\Entity\AccountMember;
use App\Entity\User;
use App\Mail\InvitationNotifier;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Compte partagé : le propriétaire premium invite un opérateur ; l'opérateur accepte ou quitte le compte. */
final class AccountController
{
    private const VALIDITY = '+7 days';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccountContext $account,
        private readonly InvitationNotifier $notifier,
    ) {
    }

    #[IsGranted('OWNER_ONLY')]
    #[Route('/account/invitations', methods: ['POST'])]
    public function invite(Request $request, #[CurrentUser] User $owner): Response
    {
        if (!$owner->isPremium()) {
            return $this->problem(402, 'premium_required', 'Inviter un opérateur nécessite le plan premium.');
        }
        $data = json_decode($request->getContent(), true);
        $email = \is_array($data) && \is_string($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : '';
        if ('' === $email || mb_strlen($email) > 255 || false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            return $this->problem(422, 'invalid_email', 'Adresse e-mail invalide.');
        }
        if ($email === mb_strtolower($owner->getEmail())) {
            return $this->problem(422, 'invalid_email', 'Vous ne pouvez pas vous inviter vous-même.');
        }

        $current = $this->openMember($owner);
        if (null !== $current && AccountMember::PENDING === $current->getStatus() && $current->isExpired()) {
            $current->setStatus(AccountMember::REVOKED);
            $this->em->flush();
            $current = null;
        }
        if (null !== $current) {
            return $this->problem(409, 'member_exists', 'Un opérateur est déjà invité. Révoquez-le avant d\'en inviter un autre.');
        }

        $invitee = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (null !== $invitee && $this->isLinked($invitee)) {
            return $this->problem(409, 'invitee_unavailable', 'Cette personne est déjà liée à un autre compte partagé.');
        }

        $token = $this->newToken();
        $member = (new AccountMember($owner, $email, new \DateTimeImmutable(self::VALIDITY)))->setTokenHash(SessionManager::hash($token));
        $this->em->persist($member);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->problem(409, 'member_exists', 'Un opérateur est déjà invité.');
        }
        $sent = $this->notifier->invite($member, $token);

        return new JsonResponse($this->payload($member) + ['emailSent' => $sent], Response::HTTP_CREATED);
    }

    #[IsGranted('OWNER_ONLY')]
    #[Route('/account/members', methods: ['GET'])]
    public function members(#[CurrentUser] User $owner): Response
    {
        $member = $this->openMember($owner);

        return new JsonResponse([
            'member' => null === $member ? null : $this->payload($member),
            'suspended' => null !== $member && !$owner->isPremium(),
        ]);
    }

    #[IsGranted('OWNER_ONLY')]
    #[Route('/account/members/{id}', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function revoke(int $id, #[CurrentUser] User $owner): Response
    {
        $member = $this->ownedMember($id, $owner);
        if (null === $member) {
            return $this->problem(404, 'not_found', 'Invitation introuvable.');
        }
        $member->setStatus(AccountMember::REVOKED);
        $this->em->flush();
        $this->account->reset();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[IsGranted('OWNER_ONLY')]
    #[Route('/account/members/{id}/resend', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resend(int $id, #[CurrentUser] User $owner): Response
    {
        $member = $this->ownedMember($id, $owner);
        if (null === $member) {
            return $this->problem(404, 'not_found', 'Invitation introuvable.');
        }
        if (AccountMember::PENDING !== $member->getStatus()) {
            return $this->problem(409, 'not_pending', 'Cette invitation a déjà été acceptée.');
        }
        $token = $this->newToken();
        $member->setTokenHash(SessionManager::hash($token))->setExpiresAt(new \DateTimeImmutable(self::VALIDITY));
        $this->em->flush();

        return new JsonResponse($this->payload($member) + ['emailSent' => $this->notifier->invite($member, $token)]);
    }

    /** Ouverte à tout utilisateur connecté : l'invité n'a pas encore de lien avec le compte. */
    #[Route('/account/invitations/accept', methods: ['POST'])]
    public function accept(Request $request, #[CurrentUser] User $user): Response
    {
        $data = json_decode($request->getContent(), true);
        $token = \is_array($data) && \is_string($data['token'] ?? null) ? $data['token'] : '';
        if ('' === $token) {
            return $this->problem(422, 'invalid_token', 'Le champ « token » est obligatoire.');
        }

        $member = $this->em->getRepository(AccountMember::class)->findOneBy(['tokenHash' => SessionManager::hash($token), 'status' => AccountMember::PENDING]);
        if (null === $member || $member->isExpired()) {
            return $this->problem(410, 'invitation_gone', 'Cette invitation est expirée, révoquée ou déjà utilisée.');
        }
        if (mb_strtolower($user->getEmail()) !== $member->getEmail()) {
            return $this->problem(403, 'wrong_account', sprintf('Cette invitation est destinée à %s. Connectez-vous avec ce compte Google.', $member->getEmail()));
        }
        if ($this->isLinked($user)) {
            return $this->problem(409, 'already_linked', 'Votre compte est déjà lié à un autre compte partagé.');
        }

        $member->setMember($user)->setStatus(AccountMember::ACTIVE)->setTokenHash(null)->setAcceptedAt(new \DateTimeImmutable());
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->problem(409, 'already_linked', 'Votre compte est déjà lié à un autre compte partagé.');
        }
        $this->account->reset();

        return new JsonResponse(['ownerEmail' => $member->getOwner()->getEmail()]);
    }

    /** L'opérateur quitte le compte partagé. */
    #[Route('/account/membership', methods: ['DELETE'])]
    public function leave(#[CurrentUser] User $user): Response
    {
        $member = $this->account->membershipFor($user);
        if (null === $member) {
            return $this->problem(404, 'not_found', 'Vous n\'êtes opérateur d\'aucun compte.');
        }
        $member->setStatus(AccountMember::REVOKED);
        $this->em->flush();
        $this->account->reset();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** Déjà opérateur d'un compte, ou propriétaire d'un opérateur actif. */
    private function isLinked(User $user): bool
    {
        return null !== $this->account->membershipFor($user) || AccountMember::ACTIVE === $this->openMember($user)?->getStatus();
    }

    /** Membre ouvert (en attente ou actif) du compte d'un propriétaire. */
    private function openMember(User $owner): ?AccountMember
    {
        foreach ($this->em->getRepository(AccountMember::class)->findBy(['owner' => $owner]) as $m) {
            if ($m->isOpen()) {
                return $m;
            }
        }

        return null;
    }

    private function ownedMember(int $id, User $owner): ?AccountMember
    {
        $m = $this->em->getRepository(AccountMember::class)->find($id);

        return null !== $m && $m->getOwner()->getId() === $owner->getId() && $m->isOpen() ? $m : null;
    }

    private function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** @return array<string, mixed> */
    private function payload(AccountMember $m): array
    {
        return [
            'id' => $m->getId(),
            'email' => $m->getEmail(),
            'status' => $m->getStatus(),
            'expired' => AccountMember::PENDING === $m->getStatus() && $m->isExpired(),
            'expiresAt' => $m->getExpiresAt()->format(\DATE_ATOM),
            'acceptedAt' => $m->getAcceptedAt()?->format(\DATE_ATOM),
        ];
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
