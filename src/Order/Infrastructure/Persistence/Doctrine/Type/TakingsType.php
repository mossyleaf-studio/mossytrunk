<?php

declare(strict_types=1);

namespace App\Order\Infrastructure\Persistence\Doctrine\Type;

use App\Order\Domain\Taking;
use App\Order\Domain\Takings;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonbType;
use Symfony\Component\Uid\Ulid;

final class TakingsType extends JsonbType
{
    public const string NAME = 'takings';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return parent::convertToDatabaseValue(
            $value instanceof Takings ? array_map(static fn (Taking $taking): array => ['takenWith' => $taking->takenWith->toRfc4122(), 'quantity' => $taking->quantity, 'countedFrom' => $taking->countedFrom?->toRfc4122()], $value->entries()) : null,
            $platform,
        );
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Takings
    {
        /** @var list<array{takenWith: string, quantity: int, countedFrom?: string|null}>|null $stored */
        $stored = parent::convertToPHPValue($value, $platform);
        if (null === $stored) {
            return null;
        }

        return array_reduce($stored, static function (?Takings $takings, array $row): Takings {
            $taking = Takings::of(new Taking(Ulid::fromString($row['takenWith']), $row['quantity'], isset($row['countedFrom']) ? Ulid::fromString($row['countedFrom']) : null));

            return $takings?->plus($taking) ?? $taking;
        });
    }
}
