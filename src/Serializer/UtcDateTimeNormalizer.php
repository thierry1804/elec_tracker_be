<?php

namespace App\Serializer;

use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/** Sortie : 2026-11-28T09:00:00.000Z. Entrée : ISO 8601 strict avec Z ou offset. */
final class UtcDateTimeNormalizer implements NormalizerInterface, DenormalizerInterface
{
    private const PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/';

    public function getSupportedTypes(?string $format): array
    {
        return [
            \DateTimeInterface::class => true,
            \DateTimeImmutable::class => true,
            \DateTime::class => true,
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof \DateTimeInterface;
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): string
    {
        return \DateTimeImmutable::createFromInterface($data)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.v\Z');
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return is_a($type, \DateTimeInterface::class, true);
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): \DateTimeInterface
    {
        $fail = static fn (): NotNormalizableValueException => NotNormalizableValueException::createForUnexpectedDataType(
            'La date doit être une chaîne ISO 8601 valide (ex. 2026-11-28T09:00:00.000Z).',
            $data,
            ['string'],
            $context['deserialization_path'] ?? null,
            true,
        );

        if (!\is_string($data) || 1 !== preg_match(self::PATTERN, $data)) {
            throw $fail();
        }

        $withFraction = str_contains($data, '.');
        $date = \DateTimeImmutable::createFromFormat($withFraction ? 'Y-m-d\TH:i:s.uP' : 'Y-m-d\TH:i:sP', $data);
        $errors = \DateTimeImmutable::getLastErrors();
        if (false === $date || ($errors && ($errors['warning_count'] || $errors['error_count']))) {
            throw $fail();
        }

        return \DateTime::class === $type ? \DateTime::createFromImmutable($date) : $date;
    }
}
