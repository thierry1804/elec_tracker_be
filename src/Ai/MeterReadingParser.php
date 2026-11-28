<?php

namespace App\Ai;

/** Interprète la réponse JSON du modèle. Tolère du texte autour de l'objet JSON ; rejette tout ce qui n'est pas un index plausible. */
final class MeterReadingParser
{
    private const MAX_INDEX = 10_000_000;
    private const CONFIDENCES = ['high', 'medium', 'low'];

    /**
     * @return list<array{value: float, confidence: string, label: string}> vide si rien de lisible
     */
    public static function parse(string $text): array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if (false === $start || false === $end || $end < $start) {
            return [];
        }
        $data = json_decode(substr($text, $start, $end - $start + 1), true);
        if (!\is_array($data)) {
            return [];
        }

        $index = self::number($data['index'] ?? null);
        if (null === $index) {
            return [];
        }
        $confidence = \in_array($data['confidence'] ?? null, self::CONFIDENCES, true) ? $data['confidence'] : 'medium';

        $candidates = [['value' => $index, 'confidence' => $confidence, 'label' => 'Lecture de l\'IA']];

        // Variante : tous les chiffres lus comme un entier (la case décimale n'est alors pas une décimale).
        $digits = isset($data['digits']) && \is_string($data['digits']) ? preg_replace('/\D/', '', $data['digits']) : '';
        $decimals = \is_int($data['decimal_digits'] ?? null) ? $data['decimal_digits'] : 0;
        if ('' !== $digits && $decimals > 0 && \strlen($digits) <= 9) {
            $entier = self::number((float) $digits);
            if (null !== $entier && abs($entier - $index) > 1e-9) {
                $candidates[] = ['value' => $entier, 'confidence' => 'low', 'label' => 'Sans case décimale'];
            }
        }

        return $candidates;
    }

    private static function number(mixed $v): ?float
    {
        if (\is_string($v)) {
            $v = str_replace(',', '.', trim($v));
            if (!is_numeric($v)) {
                return null;
            }
        }
        if (!\is_int($v) && !\is_float($v) && !is_numeric($v)) {
            return null;
        }
        $f = (float) $v;

        return is_finite($f) && $f >= 0 && $f < self::MAX_INDEX ? round($f, 3) : null;
    }
}
