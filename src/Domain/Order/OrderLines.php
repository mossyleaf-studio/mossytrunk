<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Shared\Exception\NotFound;
use App\Domain\Shared\Money;
use App\Domain\Shared\SellableItem;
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
            $this->lines->add(new OrderLine($this->order, $ordered->item, $ordered->quantity, $ordered->cost()));

            return;
        }

        $twin->add($ordered->quantity, $ordered->cost());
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
            $twin->add($line->quantity(), $line->cost());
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
            $twin->add($line->quantity(), $line->cost());
            $this->lines->removeElement($line);
        }
    }

    /**
     * @return list<OrderLine>
     */
    public function matching(Ulid $productId, ?string $variant): array
    {
        return array_values(array_filter($this->all(), static fn (OrderLine $line): bool => $line->isFor($productId, $variant)));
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
