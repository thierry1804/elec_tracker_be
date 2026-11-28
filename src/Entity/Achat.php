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
#[ORM\Table(name: 'achat', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
#[ORM\Index(name: 'idx_achat_compteur_date', columns: ['compteur_pk', 'date'])]
#[ORM\UniqueConstraint(name: 'uniq_achat_user_id', columns: ['user_id', 'id'])]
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
class Achat implements OwnedInterface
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

    #[ORM\Column(name: 'montant_ar', type: Types::FLOAT)]
    #[Assert\GreaterThan(value: 0, message: 'montantAr doit être strictement supérieur à 0.')]
    private float $montantAr = 0.0;

    #[ORM\Column(name: 'credit_kwh', type: Types::FLOAT)]
    #[Assert\GreaterThan(value: 0, message: 'creditKwh doit être strictement supérieur à 0.')]
    private float $creditKwh = 0.0;

    #[ORM\Column(name: 'prix_unitaire_ar_per_kwh', type: Types::FLOAT)]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'prixUnitaireArPerKwh doit être supérieur ou égal à 0.')]
    private float $prixUnitaireArPerKwh = 0.0;

    #[Assert\Callback]
    public function validateFinite(ExecutionContextInterface $context): void
    {
        foreach (['montantAr' => $this->montantAr, 'creditKwh' => $this->creditKwh, 'prixUnitaireArPerKwh' => $this->prixUnitaireArPerKwh] as $field => $value) {
            if (!is_finite($value)) {
                $context->buildViolation('Doit être un nombre fini.')->atPath($field)->addViolation();
            }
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

    public function getMontantAr(): float
    {
        return $this->montantAr;
    }

    public function setMontantAr(float $montantAr): static
    {
        $this->montantAr = $montantAr;

        return $this;
    }

    public function getCreditKwh(): float
    {
        return $this->creditKwh;
    }

    public function setCreditKwh(float $creditKwh): static
    {
        $this->creditKwh = $creditKwh;

        return $this;
    }

    public function getPrixUnitaireArPerKwh(): float
    {
        return $this->prixUnitaireArPerKwh;
    }

    public function setPrixUnitaireArPerKwh(float $prixUnitaireArPerKwh): static
    {
        $this->prixUnitaireArPerKwh = $prixUnitaireArPerKwh;

        return $this;
    }
}
