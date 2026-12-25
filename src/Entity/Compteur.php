<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\State\ClientIdProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'compteur', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
#[ORM\UniqueConstraint(name: 'uniq_compteur_user_id', columns: ['user_id', 'id'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(processor: ClientIdProcessor::class, security: "is_granted('OWNER_ONLY')"),
        new Put(processor: ClientIdProcessor::class, extraProperties: ['standard_put' => false], security: "is_granted('OWNER_ONLY')"),
        new Delete(security: "is_granted('OWNER_ONLY')"),
    ],
    paginationEnabled: false,
)]
class Compteur implements OwnedInterface
{
    public const MODES = ['prepaye', 'postpaye'];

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

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 120)]
    private string $nom = '';

    #[ORM\Column(length: 20, options: ['default' => 'prepaye'])]
    #[Assert\Choice(choices: self::MODES, message: 'Le mode doit être "prepaye" ou "postpaye".')]
    private string $mode = 'prepaye';

    /** Compteur principal dont celui-ci est un divisionnaire. Supprimer le principal détache, sans rien effacer d'autre. */
    #[ORM\ManyToOne(targetEntity: Compteur::class)]
    #[ORM\JoinColumn(name: 'parent_pk', referencedColumnName: 'pk', nullable: true, onDelete: 'SET NULL')]
    private ?Compteur $parent = null;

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

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = trim($nom);

        return $this;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function setMode(string $mode): static
    {
        $this->mode = $mode;

        return $this;
    }

    public function getParent(): ?Compteur
    {
        return $this->parent;
    }

    public function setParent(?Compteur $parent): static
    {
        $this->parent = $parent;

        return $this;
    }
}
