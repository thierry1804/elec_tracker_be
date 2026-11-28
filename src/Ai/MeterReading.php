<?php

namespace App\Ai;

/** Résultat d'une lecture : lectures candidates (la plus probable d'abord) et consommation de jetons. */
final readonly class MeterReading
{
    /**
     * @param list<array{value: float, confidence: string, label: string}> $candidates
     */
    public function __construct(
        public array $candidates,
        public int $inputTokens,
        public int $outputTokens,
        public string $model,
        public ?string $messageId = null,
    ) {
    }
}
