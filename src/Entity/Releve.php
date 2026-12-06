<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Doctrine\Filter\CompteurFilter;
use App\State\ClientIdProcessor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
#[ORM\Table(name: 'releve', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
#[ORM\Index(name: 'idx_releve_compteur_date', columns: ['compteur_pk', 'date'])]
#[ORM\UniqueConstraint(name: 'uniq_releve_user_id', columns: ['user_id', 'id'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(processor: ClientIdProcessor::class),
        new Put(processor: ClientIdProcessor::class, extraProperties: ['standard_put' => false]),
        new Delete(),
    ],
    paginationEnabled: false,
)]
#[ApiFilter(CompteurFilter::class)]
class Releve implements OwnedInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[ApiProperty(identifier: false, readable: false, writable: false)]
    private ?int $pk = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    #[ApiProperty(readable: false, writable: false)]
    private ?User $user = null;

    #[ORM\Column(length: 64)]
    #[ApiProperty(identifier: true, writable: true)]
    #[Assert\NotBlank(message: "L'id est obligatoire.")]
    #[Assert\Regex(pattern: '/^[A-Za-z0-9_-]{1,64}$/', message: "L'id doit contenir 1 à 64 caractères parmi A-Z a-z 0-9 _ -.")]
    private string $id = '';

    #[ORM\ManyToOne(targetEntity: Compteur::class)]
    #[ORM\JoinColumn(name: 'compteur_pk', referencedColumnName: 'pk', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Le compteur est obligatoire.')]
    private ?Compteur $compteur = null;

    #[ORM\Column(type: 'utc_datetime_ms')]
    #[Assert\NotNull(message: 'La date est obligatoire.')]
    private ?\DateTimeImmutable $date = null;

    #[ORM\Column(name: 'credit_restant_kwh', type: Types::FLOAT)]
    private float $creditRestantKwh = 0.0;

    #[ORM\Column(name: 'from_achat', type: Types::BOOLEAN, options: ['default' => 0])]
    private bool $fromAchat = false;

    #[ORM\Column(name: 'sent_to_jirama_at', type: 'utc_datetime_ms', nullable: true)]
    private ?\DateTimeImmutable $envoyeJiramaLe = null;

    #[Assert\Callback]
    public function validateFinite(ExecutionContextInterface $context): void
    {
        if (!is_finite($this->creditRestantKwh)) {
            $context->buildViolation('Doit être un nombre fini.')->atPath('creditRestantKwh')->addViolation();
        }
    }

    #[Ignore]
    public function getPk(): ?int
    {
        return $this->pk;
    }

    #[Ignore]
    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getCompteur(): ?Compteur
    {
        return $this->compteur;
    }

    public function setCompteur(?Compteur $compteur): static
    {
        $this->compteur = $compteur;

        return $this;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getCreditRestantKwh(): float
    {
        return $this->creditRestantKwh;
    }

    public function setCreditRestantKwh(float $creditRestantKwh): static
    {
        $this->creditRestantKwh = $creditRestantKwh;

        return $this;
    }

    public function isFromAchat(): bool
    {
        return $this->fromAchat;
    }

    public function setFromAchat(bool $fromAchat): static
    {
        $this->fromAchat = $fromAchat;

        return $this;
    }

    public function getEnvoyeJiramaLe(): ?\DateTimeImmutable
    {
        return $this->envoyeJiramaLe;
    }

    public function setEnvoyeJiramaLe(?\DateTimeImmutable $envoyeJiramaLe): static
    {
        $this->envoyeJiramaLe = $envoyeJiramaLe;

        return $this;
    }
}
