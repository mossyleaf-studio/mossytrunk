<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

use App\Purchasing\Domain\Exception\DiscountExceedsLines;
use App\Purchasing\Domain\Exception\OrderedTwice;
use App\Purchasing\Domain\Exception\ReceivedQuantityMissing;
use App\Shared\Domain\CostAllocation;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use Doctrine\Common\Collections\Collection;

final readonly class SupplierOrderLines
{
    /**
     * @param Collection<int, SupplierOrderLine> $lines
     */
    public function __construct(private Collection $lines)
    {
    }

    public function lineFor(ItemKey $key): ?SupplierOrderLine
    {
        return $this->lines->findFirst(static fn (int $position, SupplierOrderLine $line): bool => $line->isFor($key));
    }

    /**
     * @param list<PurchasedItem> $items
     */
    public function replace(SupplierOrder $owner, array $items): void
    {
        $this->lines->clear();
        foreach ($items as $position => $purchased) {
            if (null !== $this->lineFor(new ItemKey($purchased->productId, $purchased->item->variant))) {
                throw new OrderedTwice($purchased->item->label());
            }
            $line = new SupplierOrderLine($owner, $purchased, $position);
            if ($owner->isReceived()) {
                $line->receive($purchased->received ?? throw new ReceivedQuantityMissing($line->label()));
            }
            $this->lines->add($line);
        }
    }

    public function absorb(SupplierOrder $owner, SupplierOrderLine $line): void
    {
        $twin = $this->lineFor(new ItemKey($line->productId(), $line->variant()));
        if (null === $twin) {
            $this->lines->add($line->copyInto($owner, $this->lines->count()));
        } else {
            $twin->absorb($line);
        }
    }

    public function move(ItemKey $from, SellableItem $to): void
    {
        $line = $this->lineFor($from);
        $target = $to->key();
        if (null === $line || null === $target) {
            return;
        }
        $twin = $this->lineFor($target);
        if (null === $twin) {
            $line->moveTo($target, $to->label());

            return;
        }
        $twin->absorb($line);
        $this->lines->removeElement($line);
    }

    /**
     * @return list<SupplierOrderLine>
     */
    public function sorted(): array
    {
        $lines = $this->lines->toArray();
        usort($lines, static fn (SupplierOrderLine $a, SupplierOrderLine $b): int => $a->position() <=> $b->position());

        return $lines;
    }

    public function subtotal(): Money
    {
        return Money::sum(array_map(static fn (SupplierOrderLine $line): Money => $line->totalPrice(), $this->sorted()));
    }

    public function orderedUnits(): int
    {
        return array_sum(array_map(static fn (SupplierOrderLine $line): int => $line->orderedQuantity(), $this->sorted()));
    }

    public function receivedUnits(): int
    {
        return array_sum(array_map(static fn (SupplierOrderLine $line): int => (int) $line->receivedQuantity(), $this->sorted()));
    }

    public function allocate(Money $discount, Money $deliveryFees): void
    {
        $lines = $this->sorted();
        if ($discount->greaterThan($this->subtotal())) {
            throw new DiscountExceedsLines();
        }

        $discounts = CostAllocation::proportionally($discount, array_map(static fn (SupplierOrderLine $line): Money => $line->totalPrice(), $lines));
        $fees = CostAllocation::equally($deliveryFees, \count($lines));
        foreach ($lines as $index => $line) {
            $line->share($discounts[$index], $fees[$index]);
        }
    }
}
