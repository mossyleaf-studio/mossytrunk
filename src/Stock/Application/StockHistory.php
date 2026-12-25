<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\Product;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final class StockHistory
{
    /** @var array<string, list<StockCheck>> */
    private array $checksOfEvent = [];

    /** @var array<string, list<StockCheck>>|null */
    private ?array $checksCounting = null;

    /** @var list<Ulid> */
    private array $productIds = [];

    /** @var array<string, array{array<string, array<string, Order>>, array<string, array<string, Order>>}> */
    private array $ordersOfEvent = [];

    /** @var array<string, StockItem> */
    private array $items = [];

    public function __construct(
        private readonly StockCheckRepository $checks,
        private readonly OrderRepository $orders,
        private readonly StockRepository $stock,
    ) {
    }

    /**
     * @param list<Ulid>       $productIds
     * @param \Closure(): void $rewrite
     */
    public function during(array $productIds, \Closure $rewrite): void
    {
        $this->productIds = $productIds;
        try {
            $rewrite();
        } finally {
            $this->checksCounting = null;
            $this->productIds = $this->checksOfEvent = $this->ordersOfEvent = $this->items = [];
        }
    }

    /**
     * @return list<StockCheck>
     */
    public function checksOfEvent(Ulid $eventId): array
    {
        return $this->checksOfEvent[(string) $eventId] ??= $this->checks->ofEvent($eventId);
    }

    /**
     * @return list<StockCheck>
     */
    public function checksCounting(Ulid $productId): array
    {
        $this->checksCounting ??= $this->byProduct($this->checks->countingProducts($this->productIds));

        return $this->checksCounting[(string) $productId] ?? [];
    }

    /**
     * @return array<string, Order>
     */
    public function ordersAt(Ulid $eventId, Ulid $productId, bool $supply): array
    {
        $this->ordersOfEvent[(string) $eventId] ??= $this->indexed($this->orders->placedAt($eventId));

        return $this->ordersOfEvent[(string) $eventId][(int) $supply][(string) $productId] ?? [];
    }

    public function item(Product $product, ?string $variant): StockItem
    {
        return $this->items[$product->id().'|'.$variant] ??= $this->stock->for($product, $variant);
    }

    /**
     * @param list<StockCheck> $checks
     *
     * @return array<string, list<StockCheck>>
     */
    private function byProduct(array $checks): array
    {
        $counting = [];
        foreach ($checks as $check) {
            $products = [];
            foreach ($check->lines() as $line) {
                $products[(string) $line->productId()] = true;
            }
            foreach (array_keys($products) as $productId) {
                $counting[$productId][] = $check;
            }
        }

        return $counting;
    }

    /**
     * @param list<Order> $orders
     *
     * @return array{array<string, array<string, Order>>, array<string, array<string, Order>>}
     */
    private function indexed(array $orders): array
    {
        $selling = $using = [];
        foreach ($orders as $order) {
            $id = (string) $order->id();
            foreach ($order->lines() as $line) {
                $selling[(string) $line->productId()][$id] = $order;
            }
            foreach ($order->supplySet()->items() as $supply) {
                $using[(string) $supply->productId()][$id] = $order;
            }
        }

        return [$selling, $using];
    }
}
