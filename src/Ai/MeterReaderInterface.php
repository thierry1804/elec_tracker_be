<?php

namespace App\Ai;

interface MeterReaderInterface
{
    /**
     * @param string $imageBase64 image encodée en base64 (sans préfixe data:)
     *
     * @throws MeterReadingFailed
     */
    public function read(string $apiKey, string $model, string $imageBase64, string $mediaType, ?float $previousIndex): MeterReading;
}
