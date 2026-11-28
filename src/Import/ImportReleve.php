<?php

namespace App\Import;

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
