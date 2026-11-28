<?php

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\PhpDateTimeMappingType;
use Doctrine\DBAL\Types\Type;

/** DATETIME(3) stocké en UTC, millisecondes conservées. */
final class UtcDateTimeMsType extends Type implements PhpDateTimeMappingType
{
    private const FORMAT = 'Y-m-d H:i:s.v';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform instanceof AbstractMySQLPlatform
            ? 'DATETIME(3)'
            : $platform->getDateTimeTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \DateTimeImmutable) {
            return $value->setTimezone(new \DateTimeZone('UTC'))->format(self::FORMAT);
        }

        throw InvalidType::new($value, self::class, ['null', \DateTimeImmutable::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        if ($value === null || $value instanceof \DateTimeImmutable) {
            return $value;
        }

        $utc = new \DateTimeZone('UTC');
        foreach ([self::FORMAT, 'Y-m-d H:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value, $utc);
            if ($date !== false) {
                return $date;
            }
        }

        throw InvalidFormat::new((string) $value, self::class, self::FORMAT, null);
    }
}
