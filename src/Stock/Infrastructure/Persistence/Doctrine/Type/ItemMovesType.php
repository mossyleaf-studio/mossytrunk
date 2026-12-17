<?php

declare(strict_types=1);

namespace App\Stock\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\ItemKey;
use App\Stock\Domain\ItemMove;
use App\Stock\Domain\ItemMoves;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonbType;
use Symfony\Component\Uid\Ulid;

final class ItemMovesType extends JsonbType
{
    public const string NAME = 'item_moves';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return parent::convertToDatabaseValue(
            $value instanceof ItemMoves ? array_map(static fn (ItemMove $move): array => ['productId' => $move->from->productId->toRfc4122(), 'variant' => $move->from->variant, 'at' => $move->at->toRfc4122()], $value->entries()) : null,
            $platform,
        );
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?ItemMoves
    {
        /** @var list<array{productId: string, variant: string|null, at: string}>|null $stored */
        $stored = parent::convertToPHPValue($value, $platform);

        return null === $stored ? null : new ItemMoves(array_map(static fn (array $row): ItemMove => new ItemMove(new ItemKey(Ulid::fromString($row['productId']), $row['variant']), Ulid::fromString($row['at'])), $stored));
    }
}
