<?php

namespace App\Tests\Ai;

use App\Ai\MeterReaderInterface;
use App\Ai\MeterReading;
use App\Ai\MeterReadingFailed;

/** Lecteur factice : aucun appel réseau. Le contenu de la clé pilote le scénario ; `$calls` compte les lectures. */
final class FakeMeterReader implements MeterReaderInterface
{
    public static int $calls = 0;
    public static ?string $lastModel = null;
    public static ?float $lastPrevious = null;

    public function read(string $apiKey, string $model, string $imageBase64, string $mediaType, ?float $previousIndex): MeterReading
    {
        ++self::$calls;
        self::$lastModel = $model;
        self::$lastPrevious = $previousIndex;

        if (str_contains($apiKey, 'rejetee')) {
            throw new MeterReadingFailed(MeterReadingFailed::KEY_REJECTED, 'Clé API refusée par Anthropic.');
        }
        if (str_contains($apiKey, 'illisible')) {
            throw new MeterReadingFailed(MeterReadingFailed::UNREADABLE, 'Aucun index lisible sur la photo.', 1000, 100);
        }
        if (str_contains($apiKey, 'panne')) {
            throw new MeterReadingFailed(MeterReadingFailed::UNREACHABLE, 'API Anthropic injoignable.');
        }

        return new MeterReading(
            [
                ['value' => 17.6, 'confidence' => 'high', 'label' => 'Lecture de l\'IA'],
                ['value' => 176.0, 'confidence' => 'low', 'label' => 'Sans case décimale'],
            ],
            inputTokens: 1000,
            outputTokens: 100,
            model: $model,
            messageId: 'msg_test_123',
        );
    }
}
