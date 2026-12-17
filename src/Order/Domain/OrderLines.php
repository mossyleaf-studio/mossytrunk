<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Ulid;

final readonly class OrderLines
{
    /**
     * @param Collection<int, OrderLine> $lines
     */
    public function __construct(
        private Order $order,
        private Collection $lines,
    ) {
    }

    public function add(OrderedItem $ordered): void
    {
        $twin = $this->twinOf($ordered->item);
        if (null === $twin) {
            $this->lines->add(new OrderLine($this->order, $ordered->item, $ordered->quantity, $ordered->knownCost(), $ordered->explained));

            return;
        }

        $twin->add($ordered->quantity, $ordered->knownCost(), $ordered->explained, new Ulid());
    }

    /**
     * @param list<OrderLine> $others
     */
    public function absorb(array $others): void
    {
        foreach ($others as $line) {
            $twin = $this->twinOf($line->sellable());
            if (null === $twin) {
                $this->lines->add($line->copyInto($this->order));
                continue;
            }
            $twin->add($line->quantity(), $line->knownCost(), $line->explained(), $line->withdrawnAt());
        }
    }

    /**
     * @param list<OrderLine> $moving
     */
    public function move(array $moving, SellableItem $to): void
    {
        foreach ($moving as $line) {
            $twin = $this->twinOf($to->at($line->unitPrice()), $line);
            if (null === $twin) {
                $line->reassign($to);
                continue;
            }
            $twin->add($line->quantity(), $line->knownCost(), $line->explained(), $line->withdrawnAt());
            $this->lines->removeElement($line);
        }
    }

    public function fillMissingCosts(ItemKey $key, Money $unitCost): int
    {
        $filled = 0;
        foreach ($this->lines as $line) {
            if ($line->hasUnknownCost() && $line->isFor($key)) {
                $line->costAt($unitCost);
                ++$filled;
            }
        }

        return $filled;
    }

    /**
     * @param callable(int, Money): ?Money $newCost
     */
    public function recost(ItemKey $key, callable $newCost): int
    {
        return \count(array_filter($this->matching($key), static fn (OrderLine $line): bool => $line->recost($newCost)));
    }

    public function raiseTo(ItemKey $key, Money $unitPrice): Money
    {
        return Money::sum(array_map(static fn (OrderLine $line): Money => $line->raiseTo($unitPrice), $this->matching($key)));
    }

    public function unknownCosts(): int
    {
        return \count(array_filter($this->all(), static fn (OrderLine $line): bool => $line->hasUnknownCost()));
    }

    public function unidentified(): int
    {
        return \count(array_filter($this->all(), static fn (OrderLine $line): bool => $line->sellsUnknownProduct()));
    }

    public function itemCount(): int
    {
        return array_sum(array_map(static fn (OrderLine $line): int => $line->quantity(), $this->all()));
    }

    /**
     * @param list<Ulid> $alongWith
     *
     * @return non-empty-list<OrderLine>
     */
    public function toSplit(Ulid $lineId, array $alongWith): array
    {
        $lines = [(string) $lineId => $this->find($lineId)];
        foreach ($alongWith as $otherId) {
            $lines[(string) $otherId] ??= $this->find($otherId);
        }

        return array_values($lines);
    }

    /**
     * @return list<OrderLine>
     */
    public function matching(ItemKey $key): array
    {
        return array_values(array_filter($this->all(), static fn (OrderLine $line): bool => $line->isFor($key)));
    }

    /**
     * @param list<OrderLine>   $removed
     * @param list<OrderedItem> $items
     */
    public function replace(array $removed, array $items): void
    {
        foreach ($removed as $line) {
            $this->lines->removeElement($line);
        }
        foreach ($items as $ordered) {
            $this->add($ordered);
        }
    }

    public function find(Ulid $lineId): OrderLine
    {
        return $this->lines->findFirst(static fn (int $key, OrderLine $line): bool => $line->id()->equals($lineId))
            ?? throw new NotFound('order_line', (string) $lineId);
    }

    public function total(): Money
    {
        return Money::sum($this->lines->map(static fn (OrderLine $line): Money => $line->total())->toArray());
    }

    /**
     * @return list<OrderLine>
     */
    public function all(): array
    {
        return array_values($this->lines->toArray());
    }

    private function twinOf(SellableItem $item, ?OrderLine $except = null): ?OrderLine
    {
        return $this->lines->findFirst(static fn (int $key, OrderLine $line): bool => $line !== $except && $line->sellsAt($item));
    }
}
