<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\SupplyNotOnChannel;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Ulid;

final readonly class OrderSupplies
{
    /**
     * @param Collection<int, OrderSupply> $supplies
     */
    public function __construct(
        private Order $order,
        private Collection $supplies,
    ) {
    }

    public function add(SellableItem $supply, int $quantity, Money $cost, int $explained = 0): void
    {
        $key = $supply->key() ?? throw new SupplyNotOnChannel($supply->label(), $this->order->reference());
        $twin = $this->supplies->findFirst(static fn (int $position, OrderSupply $held): bool => $held->isFor($key));
        if (null === $twin) {
            $this->supplies->add(new OrderSupply($this->order, $key->productId, $supply, $quantity, $cost, $explained));
        } else {
            $twin->add($quantity, $cost, $explained, new Ulid());
        }
    }

    /**
     * @param list<OrderSupply> $others
     */
    public function absorb(array $others): void
    {
        foreach ($others as $supply) {
            $twin = $this->supplies->findFirst(static fn (int $key, OrderSupply $held): bool => $held->isFor(new ItemKey($supply->productId(), $supply->variant())));
            if (null === $twin) {
                $this->supplies->add($supply->copyInto($this->order));
            } else {
                $twin->add($supply->quantity(), $supply->cost(), $supply->explained(), $supply->withdrawnAt());
            }
        }
    }

    /**
     * @param callable(int, Money): ?Money $newCost
     */
    public function recost(ItemKey $key, callable $newCost): int
    {
        return \count(array_filter($this->supplies->toArray(), static fn (OrderSupply $supply): bool => $supply->isFor($key) && $supply->recost($newCost)));
    }

    public function remove(Ulid $supplyLineId): OrderSupply
    {
        $supply = $this->supplies->findFirst(static fn (int $key, OrderSupply $supply): bool => $supply->id()->equals($supplyLineId))
            ?? throw new NotFound('order_supply', (string) $supplyLineId);
        $this->supplies->removeElement($supply);

        return $supply;
    }
}
