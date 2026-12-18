<?php

declare(strict_types=1);

namespace App\Order\Infrastructure\Persistence\Doctrine\Type;

use App\Order\Domain\Taking;
use App\Order\Domain\Takings;
use App\Shared\Domain\ItemKey;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonbType;
use Symfony\Component\Uid\Ulid;

final class TakingsType extends JsonbType
{
    public const string NAME = 'takings';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return parent::convertToDatabaseValue(
            $value instanceof Takings ? array_map(self::row(...), $value->entries()) : null,
            $platform,
        );
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Takings
    {
        /** @var list<array{takenWith: string, quantity: int, countedFrom?: string|null, item?: array{productId: string, variant: string|null}|null}>|null $stored */
        $stored = parent::convertToPHPValue($value, $platform);
        if (null === $stored) {
            return null;
        }

        return array_reduce($stored, static function (?Takings $takings, array $row): Takings {
            $taking = Takings::of(self::taking($row));

            return $takings?->plus($taking) ?? $taking;
        });
    }

    /**
     * @return array{takenWith: string, quantity: int, countedFrom: string|null, item: array{productId: string, variant: string|null}|null}
     */
    private static function row(Taking $taking): array
    {
        return [
            'takenWith' => $taking->takenWith->toRfc4122(),
            'quantity' => $taking->quantity,
            'countedFrom' => $taking->countedFrom?->toRfc4122(),
            'item' => null === $taking->item ? null : ['productId' => $taking->item->productId->toRfc4122(), 'variant' => $taking->item->variant],
        ];
    }

    /**
     * @param array{takenWith: string, quantity: int, countedFrom?: string|null, item?: array{productId: string, variant: string|null}|null} $row
     */
    private static function taking(array $row): Taking
    {
        $item = $row['item'] ?? null;

        return new Taking(
            Ulid::fromString($row['takenWith']),
            $row['quantity'],
            isset($row['countedFrom']) ? Ulid::fromString($row['countedFrom']) : null,
            null === $item ? null : new ItemKey(Ulid::fromString($item['productId']), $item['variant']),
        );
    }
}
