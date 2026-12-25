<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderSupply;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class SaleStock
{
    public function __construct(
        private StockRepository $stock,
        private StockCheckRepository $checks,
        private ProductRepository $products,
        private TakingsRemoval $removal,
    ) {
    }

    /**
     * @param list<OrderedItem>     $items
     * @param list<StockCheck>|null $checks
     *
     * @return list<OrderedItem>
     */
    public function withdraw(?Ulid $eventId, array $items, ?array $checks = null): array
    {
        $checks ??= $this->checksAt($eventId);

        return array_map(function (OrderedItem $ordered) use ($checks): OrderedItem {
            $item = $ordered->item;
            $productId = $item->productId;
            if (null === $productId) {
                return $ordered->costing(Money::zero());
            }
            $quantity = $ordered->quantity;
            $cost = Money::zero();
            $priced = false;

            foreach ($checks as $check) {
                $explained = $check->explain(new ItemKey($productId, $item->variant), $quantity);
                $quantity -= $explained->quantity;
                $cost = $cost->add($explained->cost);
                $priced = $priced || $explained->quantity > 0;
            }

            if ($quantity > 0) {
                $stock = $this->stock->for($this->products->get($productId), $item->variant);
                $priced = $priced || $stock->hasKnownUnitCost() || !$item->buyingPrice->isZero();
                $cost = $cost->add($stock->withdraw($quantity, $item->buyingPrice));
            }

            return $priced ? $ordered->costing($cost) : $ordered;
        }, $items);
    }

    /**
     * @return list<StockCheck>
     */
    public function checksAt(?Ulid $eventId): array
    {
        return null === $eventId ? [] : $this->checks->ofEvent($eventId);
    }

    public function takeBack(Order $order, \DateTimeImmutable $returnedAt): void
    {
        foreach ($order->lines() as $line) {
            $productId = $line->productId();
            $product = null === $productId ? null : $this->products->find($productId);
            if (null !== $product && $product->sells($line->variant())) {
                $this->stock->for($product, $line->variant())->takeBack($line->quantity(), $line->cost(), $returnedAt, $order->id());
            }
        }
    }

    public function cancelSales(Order ...$orders): void
    {
        $taken = $deleted = [];
        foreach ($orders as $order) {
            $deleted[] = $order->id();
            foreach ([...$order->lines(), ...$order->supplySet()->items()] as $line) {
                $taken[] = [$order->eventId(), $line, $order->id()];
            }
        }
        $this->removal->remove($taken, $deleted);
    }

    public function giveBack(?Ulid $eventId, OrderSupply $supply): void
    {
        $this->removal->remove([[$eventId, $supply, null]]);
    }
}
