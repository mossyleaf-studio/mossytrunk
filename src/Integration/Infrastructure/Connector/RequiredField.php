<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector;

use App\Integration\Application\Exception\InvalidServicePayload;

final class RequiredField
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function string(string $service, array $payload, string ...$names): string
    {
        foreach ($names as $name) {
            $value = $payload[$name] ?? null;
            if (\is_scalar($value) && '' !== trim((string) $value)) {
                return trim((string) $value);
            }
        }

        throw new InvalidServicePayload($service, $names[0]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function number(string $service, array $payload, string ...$names): int|float|string
    {
        foreach ($names as $name) {
            $value = $payload[$name] ?? null;
            if (\is_int($value) || \is_float($value) || (\is_string($value) && is_numeric(trim($value)))) {
                return $value;
            }
        }

        throw new InvalidServicePayload($service, $names[0]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function instant(string $service, array $payload, string $name): \DateTimeImmutable
    {
        return date_create_immutable(self::string($service, $payload, $name)) ?: throw new InvalidServicePayload($service, $name);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function whole(string $service, array $payload, string $name, int $least): int
    {
        $value = $payload[$name] ?? null;

        return \is_int($value) && $value >= $least ? $value : throw new InvalidServicePayload($service, $name);
    }
}
