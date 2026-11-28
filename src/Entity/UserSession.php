<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Session opaque : seul le hash SHA-256 du jeton est stocké. */
#[ORM\Entity]
#[ORM\Table(name: 'app_session', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
class UserSession
{
    #[ORM\Id]
    #[ORM\Column(name: 'token_hash', length: 64)]
    private string $tokenHash;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'expires_at', type: 'utc_datetime_ms')]
    private \DateTimeImmutable $expiresAt;

    public function __construct(string $tokenHash, User $user, \DateTimeImmutable $expiresAt)
    {
        $this->tokenHash = $tokenHash;
        $this->user = $user;
        $this->expiresAt = $expiresAt;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }
}
