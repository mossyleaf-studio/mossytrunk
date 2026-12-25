<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderSupply;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class SaleStock
{
    public function __construct(
        private StockRepository $stock,
        private StockCheckRepository $checks,
        private ProductRepository $products,
        private WithdrawalCancellation $cancellation,
        private StockHistory $history,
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
        $this->history->during([], function () use ($order, $returnedAt): void {
            foreach ($this->soldStock($order) as [$line, $stock]) {
                $stock->takeBack($line->quantity(), $line->cost(), $returnedAt, $order->id());
            }
        });
    }

    public function cancelSales(Order ...$orders): void
    {
        $this->history->during($this->preload(array_values($orders)), function () use ($orders): void {
            foreach ($orders as $order) {
                $this->cancelSale($order);
            }
        });
    }

    public function giveBack(?Ulid $eventId, OrderSupply $supply): void
    {
        $this->history->during([$supply->productId()], fn () => $this->putBack($eventId, $supply));
    }

    private function cancelSale(Order $order): void
    {
        foreach ($this->soldStock($order) as [$line, $stock]) {
            $kept = $stock->cancelReturnOf($order->id());
            $this->cancellation->cancel($stock, $order->eventId(), $line->takings(), $kept);
        }
        foreach ($order->supplySet()->items() as $supply) {
            $this->putBack($order->eventId(), $supply);
        }
    }

    private function putBack(?Ulid $eventId, OrderSupply $supply): void
    {
        $product = $this->products->find($supply->productId());
        if (null !== $product && $product->sells($supply->variant())) {
            $this->cancellation->cancel($this->history->item($product, $supply->variant()), $eventId, $supply->takings());
        }
    }

    /**
     * @param list<Order> $orders
     *
     * @return list<Ulid>
     */
    private function preload(array $orders): array
    {
        $ids = [];
        foreach ($orders as $order) {
            foreach ($order->lines() as $line) {
                $productId = $line->productId();
                if (null !== $productId) {
                    $ids[(string) $productId] = $productId;
                }
            }
            foreach ($order->supplySet()->items() as $supply) {
                $ids[(string) $supply->productId()] = $supply->productId();
            }
        }
        $ids = array_values($ids);
        $this->products->findByIds($ids);
        $this->stock->ofProducts($ids);

        return $ids;
    }

    /**
     * @return list<array{OrderLine, StockItem}>
     */
    private function soldStock(Order $order): array
    {
        $sold = [];
        foreach ($order->lines() as $line) {
            $productId = $line->productId();
            $product = null === $productId ? null : $this->products->find($productId);
            if (null !== $product && $product->sells($line->variant())) {
                $sold[] = [$line, $this->history->item($product, $line->variant())];
            }
        }

        return $sold;
    }
}
