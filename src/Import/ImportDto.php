<?php

namespace App\Import;

use Symfony\Component\Validator\Constraints as Assert;

/** Charge utile de POST /import : reprend la forme des données du front (localStorage). */
final class ImportRequest
{
    /** @param list<ImportCompteur> $compteurs */
    public function __construct(
        #[Assert\Count(max: 50)]
        #[Assert\Valid]
        public readonly array $compteurs = [],
        #[Assert\Valid]
        public readonly ?ImportParametres $parametres = null,
    ) {
    }
}

final class ImportCompteur
{
    /**
     * @param list<ImportAchat>  $achats
     * @param list<ImportReleve> $releves
     */
    public function __construct(
        public readonly string $id,
        public readonly string $nom,
        public readonly string $mode = 'prepaye',
        #[Assert\Valid]
        public readonly array $achats = [],
        #[Assert\Valid]
        public readonly array $releves = [],
    ) {
    }
}

final class ImportAchat
{
    public function __construct(
        public readonly string $id,
        public readonly \DateTimeImmutable $date,
        public readonly float $montantAr,
        public readonly float $creditKwh,
        public readonly float $prixUnitaireArPerKwh,
    ) {
    }
}

final class ImportReleve
{
    public function __construct(
        public readonly string $id,
        public readonly \DateTimeImmutable $date,
        public readonly float $creditRestantKwh,
        public readonly bool $fromAchat = false,
    ) {
    }
}

final class ImportParametres
{
    /** @param array<string, string>|null $evenementsParMois */
    public function __construct(
        public readonly ?float $budgetMensuelAr = null,
        public readonly ?float $objectifKwhMois = null,
        public readonly string $uniteAffichage = 'ar',
        public readonly string $arrondiMontant = 'entier',
        public readonly string $periodeGraphiques = '30',
        public readonly ?array $evenementsParMois = null,
        public readonly ?string $compteurActifId = null,
        public readonly string $modePrincipal = 'prepaye',
    ) {
    }
}
