<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\Uid\Ulid;

final class Related
{
    /**
     * @param iterable<?Ulid> $ids
     *
     * @return list<Ulid>
     */
    public static function ids(iterable $ids): array
    {
        $unique = [];
        foreach ($ids as $id) {
            if (null !== $id) {
                $unique[(string) $id] = $id;
            }
        }

        return array_values($unique);
    }

    /**
     * @template T of object
     *
     * @param array<string, T> $byId
     *
     * @return T
     */
    public static function in(array $byId, Ulid $id, string $kind): object
    {
        return $byId[(string) $id] ?? throw new NotFound($kind, (string) $id);
    }

    /**
     * @template T of object
     *
     * @param array<string, T> $byId
     *
     * @return T|null
     */
    public static function maybe(array $byId, ?Ulid $id, string $kind): ?object
    {
        return null === $id ? null : self::in($byId, $id, $kind);
    }
}
