<?php

namespace App\Import;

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
