<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Put;
use App\State\ParametresProvider;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
#[ORM\Table(name: 'parametres', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
#[ApiResource(
    operations: [
        new Get(uriTemplate: '/parametres/{id}', provider: ParametresProvider::class),
        new Put(uriTemplate: '/parametres/{id}', provider: ParametresProvider::class, extraProperties: ['standard_put' => false]),
    ],
)]
class Parametres
{
    #[ORM\Id]
    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    #[ApiProperty(readable: false, writable: false)]
    private User $user;

    /** Toujours 1 : une seule ligne de paramètres par utilisateur. */
    #[ApiProperty(identifier: true, writable: false)]
    private int $id = 1;

    #[ORM\Column(name: 'budget_mensuel_ar', type: Types::FLOAT, nullable: true)]
    #[Assert\PositiveOrZero(message: 'budgetMensuelAr doit être supérieur ou égal à 0.')]
    private ?float $budgetMensuelAr = null;

    #[ORM\Column(name: 'objectif_kwh_mois', type: Types::FLOAT, nullable: true)]
    #[Assert\PositiveOrZero(message: 'objectifKwhMois doit être supérieur ou égal à 0.')]
    private ?float $objectifKwhMois = null;

    #[ORM\Column(name: 'unite_affichage', length: 10, options: ['default' => 'ar'])]
    #[Assert\Choice(choices: ['ar', 'kar'], message: 'uniteAffichage doit être "ar" ou "kar".')]
    private string $uniteAffichage = 'ar';

    #[ORM\Column(name: 'arrondi_montant', length: 10, options: ['default' => 'entier'])]
    #[Assert\Choice(choices: ['entier', 'decimales'], message: 'arrondiMontant doit être "entier" ou "decimales".')]
    private string $arrondiMontant = 'entier';

    #[ORM\Column(name: 'periode_graphiques', length: 10, options: ['default' => '30'])]
    #[Assert\Choice(choices: ['7', '30', '90', 'tout'], message: 'periodeGraphiques doit être "7", "30", "90" ou "tout".')]
    private string $periodeGraphiques = '30';

    /** @var array<string, string>|null */
    #[ORM\Column(name: 'evenements_par_mois', type: Types::JSON, nullable: true)]
    #[ApiProperty(openapiContext: ['type' => 'object', 'nullable' => true, 'additionalProperties' => ['type' => 'string']])]
    private ?array $evenementsParMois = null;

    #[ORM\ManyToOne(targetEntity: Compteur::class)]
    #[ORM\JoinColumn(name: 'compteur_actif_pk', referencedColumnName: 'pk', nullable: true, onDelete: 'SET NULL')]
    private ?Compteur $compteurActif = null;

    #[ORM\Column(name: 'mode_principal', length: 20, options: ['default' => 'prepaye'])]
    #[Assert\Choice(choices: Compteur::MODES, message: 'modePrincipal doit être "prepaye" ou "postpaye".')]
    private string $modePrincipal = 'prepaye';

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        foreach (['budgetMensuelAr' => $this->budgetMensuelAr, 'objectifKwhMois' => $this->objectifKwhMois] as $field => $value) {
            if (null !== $value && !is_finite($value)) {
                $context->buildViolation('Doit être un nombre fini.')->atPath($field)->addViolation();
            }
        }

        foreach ($this->evenementsParMois ?? [] as $key => $value) {
            if (1 !== preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $key) || !\is_string($value)) {
                $context->buildViolation('evenementsParMois doit être un objet { "YYYY-MM": "texte" } (mois 01 à 12, valeurs en chaînes).')
                    ->atPath('evenementsParMois')
                    ->addViolation();

                return;
            }
        }
    }

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    #[Ignore]
    public function getUser(): User
    {
        return $this->user;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getBudgetMensuelAr(): ?float
    {
        return $this->budgetMensuelAr;
    }

    public function setBudgetMensuelAr(?float $budgetMensuelAr): static
    {
        $this->budgetMensuelAr = $budgetMensuelAr;

        return $this;
    }

    public function getObjectifKwhMois(): ?float
    {
        return $this->objectifKwhMois;
    }

    public function setObjectifKwhMois(?float $objectifKwhMois): static
    {
        $this->objectifKwhMois = $objectifKwhMois;

        return $this;
    }

    public function getUniteAffichage(): string
    {
        return $this->uniteAffichage;
    }

    public function setUniteAffichage(string $uniteAffichage): static
    {
        $this->uniteAffichage = $uniteAffichage;

        return $this;
    }

    public function getArrondiMontant(): string
    {
        return $this->arrondiMontant;
    }

    public function setArrondiMontant(string $arrondiMontant): static
    {
        $this->arrondiMontant = $arrondiMontant;

        return $this;
    }

    public function getPeriodeGraphiques(): string
    {
        return $this->periodeGraphiques;
    }

    public function setPeriodeGraphiques(string $periodeGraphiques): static
    {
        $this->periodeGraphiques = $periodeGraphiques;

        return $this;
    }

    /** @return array<string, string>|null */
    public function getEvenementsParMois(): ?array
    {
        return $this->evenementsParMois;
    }

    /** Un objet vide est stocké comme null : JSON `{}` et `[]` sont indiscernables une fois décodés. */
    public function setEvenementsParMois(?array $evenementsParMois): static
    {
        $this->evenementsParMois = [] === $evenementsParMois ? null : $evenementsParMois;

        return $this;
    }

    public function getCompteurActif(): ?Compteur
    {
        return $this->compteurActif;
    }

    public function setCompteurActif(?Compteur $compteurActif): static
    {
        $this->compteurActif = $compteurActif;

        return $this;
    }

    public function getModePrincipal(): string
    {
        return $this->modePrincipal;
    }

    public function setModePrincipal(string $modePrincipal): static
    {
        $this->modePrincipal = $modePrincipal;

        return $this;
    }
}
