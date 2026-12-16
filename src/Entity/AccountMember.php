<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Opérateur invité sur le compte d'un propriétaire premium. Un seul membre ouvert (en attente ou actif)
 * par propriétaire, et un utilisateur n'est opérateur que d'un compte : `slot` vaut 1 tant que l'invitation
 * est ouverte et NULL ensuite, ce qui laisse les index uniques ignorer les lignes closes.
 */
#[ORM\Entity]
#[ORM\Table(name: 'account_member', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
#[ORM\UniqueConstraint(name: 'uniq_account_member_owner_slot', columns: ['owner_id', 'slot'])]
#[ORM\UniqueConstraint(name: 'uniq_account_member_member_slot', columns: ['member_id', 'slot'])]
class AccountMember
{
    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const REVOKED = 'revoked';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'member_id', nullable: true, onDelete: 'CASCADE')]
    private ?User $member = null;

    #[ORM\Column(length: 255)]
    private string $email;

    #[ORM\Column(length: 16)]
    private string $status = self::PENDING;

    /** 1 tant que l'invitation est ouverte (en attente ou active), NULL sinon. */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $slot = 1;

    #[ORM\Column(name: 'token_hash', length: 64, nullable: true)]
    private ?string $tokenHash = null;

    #[ORM\Column(name: 'expires_at', type: 'utc_datetime_ms')]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'created_at', type: 'utc_datetime_ms')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'accepted_at', type: 'utc_datetime_ms', nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    public function __construct(User $owner, string $email, \DateTimeImmutable $expiresAt)
    {
        $this->owner = $owner;
        $this->email = mb_strtolower(trim($email));
        $this->expiresAt = $expiresAt;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getMember(): ?User
    {
        return $this->member;
    }

    public function setMember(?User $member): static
    {
        $this->member = $member;

        return $this;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        if (!\in_array($status, [self::PENDING, self::ACTIVE, self::REVOKED], true)) {
            throw new \InvalidArgumentException('Statut inconnu : '.$status);
        }
        $this->status = $status;
        $this->slot = self::REVOKED === $status ? null : 1;
        if (self::REVOKED === $status) {
            $this->tokenHash = null;
        }

        return $this;
    }

    public function isOpen(): bool
    {
        return self::REVOKED !== $this->status;
    }

    public function getTokenHash(): ?string
    {
        return $this->tokenHash;
    }

    public function setTokenHash(?string $tokenHash): static
    {
        $this->tokenHash = $tokenHash;

        return $this;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(\DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }

    public function isExpired(?\DateTimeImmutable $now = null): bool
    {
        return $this->expiresAt <= ($now ?? new \DateTimeImmutable());
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function setAcceptedAt(?\DateTimeImmutable $acceptedAt): static
    {
        $this->acceptedAt = $acceptedAt;

        return $this;
    }
}
