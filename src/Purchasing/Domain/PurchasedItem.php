<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

use App\Purchasing\Domain\Exception\UnknownProductPurchased;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use Symfony\Component\Uid\Ulid;

final readonly class PurchasedItem
{
    public Ulid $productId;

    public function __construct(
        public SellableItem $item,
        public int $quantity,
        public Money $totalPrice,
        public ?int $received = null,
        public ?string $group = null,
    ) {
        $this->productId = $item->productId ?? throw new UnknownProductPurchased($item->label());
    }
}
