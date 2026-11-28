<?php

namespace App\Import;

use Symfony\Component\Validator\Constraints as Assert;

/** Charge utile de POST /import : reprend la forme des données du front (localStorage). */
final class ImportRequest
{
    public function __construct(
        /** @var list<ImportCompteur> */
        #[Assert\Count(max: 50)]
        #[Assert\Valid]
        public readonly array $compteurs = [],
        #[Assert\Valid]
        public readonly ?ImportParametres $parametres = null,
    ) {
    }
}
