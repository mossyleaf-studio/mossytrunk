<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use Symfony\Component\Uid\Ulid;

final class SqlValue
{
    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    public static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    public static function nullableString(mixed $value): ?string
    {
        return null === $value ? null : self::string($value);
    }

    public static function bool(mixed $value): bool
    {
        return true === $value || 1 === $value || 't' === $value || '1' === $value;
    }

    /**
     * @return list<string>
     */
    public static function strings(mixed $json): array
    {
        $values = \is_string($json) ? json_decode($json, true) : [];

        return \is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }

    public static function ulid(mixed $value): ?Ulid
    {
        return \is_string($value) ? Ulid::fromString($value) : null;
    }
}
