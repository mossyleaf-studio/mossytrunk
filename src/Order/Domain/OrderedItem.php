<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;

final readonly class OrderedItem
{
    public function __construct(
        public SellableItem $item,
        public int $quantity,
        private ?Money $cost = null,
        public int $explained = 0,
    ) {
    }

    public function costing(Money $cost): self
    {
        return new self($this->item, $this->quantity, $cost, $this->explained);
    }

    public function explaining(int $units): self
    {
        return new self($this->item, $this->quantity, $this->cost, $units);
    }

    public function cost(): Money
    {
        return $this->cost ?? $this->item->buyingPrice->multiply($this->quantity);
    }

    public function knownCost(): ?Money
    {
        return null === $this->cost && $this->item->buyingPrice->isZero() ? null : $this->cost();
    }
}
