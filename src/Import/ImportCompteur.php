<?php

namespace App\Import;

use Symfony\Component\Validator\Constraints as Assert;

final class ImportCompteur
{
    public function __construct(
        public readonly string $id,
        public readonly string $nom,
        public readonly string $mode = 'prepaye',
        /** @var list<ImportAchat> */
        #[Assert\Valid]
        public readonly array $achats = [],
        /** @var list<ImportReleve> */
        #[Assert\Valid]
        public readonly array $releves = [],
        public readonly ?string $parentId = null,
    ) {
    }
}
