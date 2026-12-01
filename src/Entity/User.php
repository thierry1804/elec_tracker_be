<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
class User implements UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'google_sub', length: 64, unique: true)]
    private string $googleSub;

    #[ORM\Column(length: 255, unique: true)]
    private string $email;

    #[ORM\Column(name: 'created_at', type: 'utc_datetime_ms')]
    private \DateTimeImmutable $createdAt;

    public const PLAN_FREE = 'free';
    public const PLAN_PREMIUM = 'premium';

    #[ORM\Column(length: 16, options: ['default' => 'free'])]
    private string $plan = self::PLAN_FREE;

    /** Fin du plan premium ; null = sans échéance. */
    #[ORM\Column(name: 'plan_until', type: 'utc_datetime_ms', nullable: true)]
    private ?\DateTimeImmutable $planUntil = null;

    #[ORM\Column(name: 'is_admin', options: ['default' => 0])]
    private bool $admin = false;

    public function __construct(string $googleSub, string $email)
    {
        $this->googleSub = $googleSub;
        $this->email = $email;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->googleSub;
    }

    public function getRoles(): array
    {
        return $this->admin ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER'];
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPlan(): string
    {
        return $this->plan;
    }

    public function getPlanUntil(): ?\DateTimeImmutable
    {
        return $this->planUntil;
    }

    public function setPlan(string $plan, ?\DateTimeImmutable $until): static
    {
        $this->plan = self::PLAN_PREMIUM === $plan ? self::PLAN_PREMIUM : self::PLAN_FREE;
        $this->planUntil = self::PLAN_PREMIUM === $this->plan ? $until : null;

        return $this;
    }

    /** Premium en cours : plan premium et échéance non dépassée (ou absente). */
    public function isPremium(?\DateTimeImmutable $now = null): bool
    {
        return self::PLAN_PREMIUM === $this->plan
            && (null === $this->planUntil || $this->planUntil > ($now ?? new \DateTimeImmutable()));
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function setAdmin(bool $admin): static
    {
        $this->admin = $admin;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }
}
