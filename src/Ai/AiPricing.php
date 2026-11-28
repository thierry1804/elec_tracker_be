<?php

namespace App\Ai;

/**
 * Modèles proposés pour la lecture de l'index et leurs tarifs, en USD par million de jetons.
 * Tarifs de l'API Anthropic au 2026-11-03 (invites jusqu'à 100 000 jetons) : à revérifier sur la page des tarifs,
 * le coût enregistré à chaque appel est calculé avec cette table.
 */
final class AiPricing
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /** @var array<string, array{label: string, input: float, output: float}> */
    public const MODELS = [
        'claude-opus-5-5' => ['label' => 'Claude Opus 5.5 (le plus précis)', 'input' => 4.00, 'output' => 20.00],
        'claude-sonnet-5-5' => ['label' => 'Claude Sonnet 5.5 (équilibré)', 'input' => 2.00, 'output' => 10.00],
        'claude-haiku-5-5' => ['label' => 'Claude Haiku 5.5 (le moins cher)', 'input' => 0.10, 'output' => 0.50],
    ];

    public static function isKnown(string $model): bool
    {
        return isset(self::MODELS[$model]);
    }

    /** Coût en USD d'un appel (arrondi à 6 décimales), 0 pour un modèle inconnu. */
    public static function cost(string $model, int $inputTokens, int $outputTokens): float
    {
        $p = self::MODELS[$model] ?? null;
        if (null === $p) {
            return 0.0;
        }

        return round(($inputTokens * $p['input'] + $outputTokens * $p['output']) / 1_000_000, 6);
    }
}
