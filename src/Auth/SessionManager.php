<?php

namespace App\Auth;

use App\Entity\User;
use App\Entity\UserSession;
use Doctrine\ORM\EntityManagerInterface;

final class SessionManager
{
    public const COOKIE = 'electracker_session';
    public const LIFETIME = '+30 days';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array{token: string, expiresAt: \DateTimeImmutable} */
    public function create(User $user): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $expiresAt = new \DateTimeImmutable(self::LIFETIME);
        $this->em->persist(new UserSession(self::hash($token), $user, $expiresAt));
        $this->em->flush();

        return ['token' => $token, 'expiresAt' => $expiresAt];
    }

    public function findUser(string $token): ?User
    {
        $session = $this->em->find(UserSession::class, self::hash($token));
        if (null === $session) {
            return null;
        }
        if ($session->getExpiresAt() <= new \DateTimeImmutable()) {
            $this->em->remove($session);
            $this->em->flush();

            return null;
        }

        return $session->getUser();
    }

    public function destroy(string $token): void
    {
        $session = $this->em->find(UserSession::class, self::hash($token));
        if (null !== $session) {
            $this->em->remove($session);
            $this->em->flush();
        }
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
