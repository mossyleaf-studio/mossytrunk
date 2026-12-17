<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\Money;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Ulid;

final class StockLots
{
    /**
     * @param Collection<int, StockLot> $lots
     */
    public function __construct(private readonly Collection $lots)
    {
    }

    public function add(StockLot $lot): void
    {
        $this->lots->add($lot);
    }

    public function remove(StockLot $lot): void
    {
        $this->lots->removeElement($lot);
    }

    /**
     * @param list<StockLot> $lots
     */
    public function addCopiesOf(array $lots, StockItem $item): void
    {
        foreach ($lots as $lot) {
            $this->add($lot->copyFor($item));
        }
    }

    public function move(StockItem $item, Ulid $fromSupplierOrderId, Ulid $toSupplierOrderId): void
    {
        $moved = $this->lotFrom($fromSupplierOrderId);
        if (null === $moved) {
            return;
        }
        $kept = $this->lotFrom($toSupplierOrderId);
        $this->remove($moved);
        if (null !== $kept) {
            $this->remove($kept);
        }
        $this->add(StockLot::mergedFrom($item, $moved, $kept, $toSupplierOrderId));
    }

    /**
     * @return list<StockLot>
     */
    public function sorted(): array
    {
        $lots = $this->lots->toArray();
        usort($lots, static fn (StockLot $a, StockLot $b): int => $a->comesBefore($b) ? -1 : 1);

        return $lots;
    }

    public function draw(int $quantity): LotConsumption
    {
        $taken = 0;
        $cost = Money::zero();
        foreach ($this->sorted() as $lot) {
            if ($taken >= $quantity) {
                break;
            }
            $consumption = $lot->consume($quantity - $taken);
            $taken += $consumption->quantity;
            $cost = $cost->add($consumption->cost);
        }

        return new LotConsumption($taken, $cost);
    }

    public function rebalance(int $onHand): void
    {
        $surplus = $this->remainingUnits() - max($onHand, 0);
        if ($surplus > 0) {
            $this->draw($surplus);
        }
        if ($surplus < 0) {
            $this->refill(-$surplus);
        }
    }

    public function restate(StockItem $item, StockLot $previous, int $quantity, Money $totalCost, \DateTimeImmutable $receivedAt): ?StockLot
    {
        $this->remove($previous);
        if ($quantity < 1) {
            return null;
        }
        $lot = StockLot::restated($item, $previous, $quantity, $totalCost, $receivedAt);
        $this->add($lot);

        return $lot;
    }

    public function returnedBy(Ulid $orderId): int
    {
        return array_sum(array_map(static fn (StockLot $lot): int => $lot->isReturnOf($orderId) ? $lot->quantity() : 0, $this->sorted()));
    }

    /**
     * @return list<ReturnedUnits>
     */
    public function returnsOf(Ulid $orderId): array
    {
        return array_values(array_map(
            static fn (StockLot $lot): ReturnedUnits => new ReturnedUnits($lot->receivedWith(), $lot->quantity()),
            array_filter($this->sorted(), static fn (StockLot $lot): bool => $lot->isReturnOf($orderId)),
        ));
    }

    public function countedFrom(Ulid $moment, LastCount $counting, LastCount $own): void
    {
        foreach (array_filter($this->sorted(), static fn (StockLot $lot): bool => $counting->countsAlone($lot->receivedWith(), $own)) as $lot) {
            $lot->countedFrom($moment);
        }
    }

    public function removeReturnsOf(Ulid $orderId, callable $counted): int
    {
        $units = 0;
        foreach ($this->sorted() as $lot) {
            if ($lot->isReturnOf($orderId) && !$counted($lot->receivedWith())) {
                $units += $lot->quantity();
                $this->remove($lot);
            }
        }

        return $units;
    }

    public function remainingValue(): Money
    {
        return Money::sum(array_map(static fn (StockLot $lot): Money => $lot->remainingValue(), $this->sorted()));
    }

    public function nextUnitCost(): ?Money
    {
        return array_find($this->sorted(), static fn (StockLot $lot): bool => !$lot->isExhausted())?->unitCost();
    }

    public function lotFrom(Ulid $supplierOrderId): ?StockLot
    {
        return $this->lots->findFirst(static fn (int $key, StockLot $lot): bool => $lot->isFrom($supplierOrderId));
    }

    public function latestPurchase(): ?StockLot
    {
        return array_find(array_reverse($this->sorted()), static fn (StockLot $lot): bool => $lot->isPurchase());
    }

    public function firstPurchaseUnitCost(): ?Money
    {
        return array_find($this->sorted(), static fn (StockLot $lot): bool => $lot->isPurchase())?->unitCost();
    }

    private function refill(int $quantity): void
    {
        foreach (array_reverse($this->sorted()) as $lot) {
            if ($quantity <= 0) {
                return;
            }
            $quantity -= $lot->refill($quantity);
        }
    }

    private function remainingUnits(): int
    {
        return array_sum(array_map(static fn (StockLot $lot): int => $lot->remaining(), $this->sorted()));
    }
}
