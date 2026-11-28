<?php

namespace App\Import;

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
