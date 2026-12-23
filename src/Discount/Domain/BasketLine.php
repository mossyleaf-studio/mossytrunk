<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use Symfony\Component\Uid\Ulid;

final readonly class BasketLine
{
    public function __construct(
        public Ulid $productId,
        public Money $unitPrice,
        public int $quantity,
        public Ulid $categoryId,
        public ?string $variant = null,
        public ?Ulid $collectionId = null,
        public ?Ulid $formatId = null,
    ) {
    }

    public static function of(SellableItem $item, int $quantity, ?Ulid $collectionId = null, ?Ulid $formatId = null): ?self
    {
        return null === $item->productId || null === $item->categoryId ? null : new self($item->productId, $item->sellingPrice, $quantity, $item->categoryId, $item->variant, $collectionId, $formatId);
    }
}
