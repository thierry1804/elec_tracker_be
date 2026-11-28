<?php

namespace App\Entity;

use App\Ai\AiPricing;
use Doctrine\ORM\Mapping as ORM;

/** Réglages de la lecture par IA d'un utilisateur. Jamais exposé tel quel par l'API : la clé reste chiffrée côté serveur. */
#[ORM\Entity]
#[ORM\Table(name: 'user_ai_config', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
class UserAiConfig
{
    #[ORM\Id]
    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(options: ['default' => false])]
    private bool $enabled = false;

    /** Clé API chiffrée (libsodium). */
    #[ORM\Column(name: 'key_encrypted', type: 'text', nullable: true)]
    private ?string $keyEncrypted = null;

    /** Quatre derniers caractères de la clé, pour la reconnaître dans l'interface. */
    #[ORM\Column(name: 'key_hint', length: 8, nullable: true)]
    private ?string $keyHint = null;

    #[ORM\Column(length: 64, options: ['default' => AiPricing::DEFAULT_MODEL])]
    private string $model = AiPricing::DEFAULT_MODEL;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getKeyEncrypted(): ?string
    {
        return $this->keyEncrypted;
    }

    public function hasKey(): bool
    {
        return null !== $this->keyEncrypted;
    }

    public function getKeyHint(): ?string
    {
        return $this->keyHint;
    }

    public function setKey(?string $encrypted, ?string $hint): static
    {
        $this->keyEncrypted = $encrypted;
        $this->keyHint = $hint;
        if (null === $encrypted) {
            $this->enabled = false;
        }

        return $this;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function setModel(string $model): static
    {
        $this->model = $model;

        return $this;
    }
}
