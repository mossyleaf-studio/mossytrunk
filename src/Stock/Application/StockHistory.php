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

    /** @var array<string, array<string, StockCheck>>|null */
    private ?array $checksCounting = null;

    /** @var list<Ulid> */
    private array $productIds = [];

    /** @var array<string, array{selling: array<string, array<string, Order>>, using: array<string, array<string, Order>>}> */
    private array $ordersOfEvent = [];

    /** @var array<string, array<string, StockItem>> */
    private array $items = [];

    public function __construct(
        private readonly StockCheckRepository $checks,
        private readonly OrderRepository $placed,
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
    public function ofEvent(Ulid $eventId): array
    {
        return $this->checksOfEvent[(string) $eventId] ??= $this->checks->ofEvent($eventId);
    }

    /**
     * @return array<string, StockCheck>
     */
    public function countingProduct(Ulid $productId): array
    {
        $this->checksCounting ??= $this->byProduct($this->checks->countingProducts($this->productIds));

        return $this->checksCounting[(string) $productId] ?? [];
    }

    /**
     * @return array<string, Order>
     */
    public function orders(Ulid $eventId, Ulid $productId, bool $supply): array
    {
        return $this->indexed($eventId)[$supply ? 'using' : 'selling'][(string) $productId] ?? [];
    }

    public function item(Product $product, ?string $variant): StockItem
    {
        return $this->items[(string) $product->id()][$variant ?? ''] ??= $this->stock->for($product, $variant);
    }

    /**
     * @param list<StockCheck> $checks
     *
     * @return array<string, array<string, StockCheck>>
     */
    private function byProduct(array $checks): array
    {
        $counting = [];
        foreach ($checks as $check) {
            foreach ($check->lines() as $line) {
                $counting[(string) $line->productId()][(string) $check->id()] = $check;
            }
        }

        return $counting;
    }

    /**
     * @return array{selling: array<string, array<string, Order>>, using: array<string, array<string, Order>>}
     */
    private function indexed(Ulid $eventId): array
    {
        return $this->ordersOfEvent[(string) $eventId] ??= $this->index($this->placed->placedAt($eventId));
    }

    /**
     * @param list<Order> $orders
     *
     * @return array{selling: array<string, array<string, Order>>, using: array<string, array<string, Order>>}
     */
    private function index(array $orders): array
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

        return ['selling' => $selling, 'using' => $using];
    }
}
