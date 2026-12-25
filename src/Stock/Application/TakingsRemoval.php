<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderRepository;
use App\Order\Domain\OrderSupply;
use App\Order\Domain\Taking;
use App\Order\Domain\Takings;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\ItemHistory;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\Movement;
use App\Stock\Domain\StockCheckLine;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class TakingsRemoval
{
    public function __construct(
        private StockCheckRepository $checks,
        private OrderRepository $placed,
        private StockRepository $stock,
        private ProductRepository $products,
    ) {
    }

    /**
     * @param list<array{?Ulid, OrderLine|OrderSupply, ?Ulid}> $taken
     * @param list<Ulid>                                       $deletedOrders
     */
    public function remove(array $taken, array $deletedOrders = []): void
    {
        $productIds = [];
        foreach ($taken as [, $line]) {
            $productId = $line->productId();
            if (null !== $productId) {
                $productIds[(string) $productId] = $productId;
            }
        }
        $productIds = array_values($productIds);
        $this->stock->ofProducts($productIds);
        $products = $this->products->findByIds($productIds);

        $asked = $removed = $sales = [];
        foreach ($taken as [$eventId, $line, $orderId]) {
            $productId = $line->productId();
            $product = null === $productId ? null : $products[(string) $productId] ?? null;
            if (null !== $product && $product->sells($line->variant())) {
                $signature = $this->signature($product, $line->variant());
                $asked[$signature] = [$product, $line->variant()];
                $removed[$signature] = [...$removed[$signature] ?? [], ...$this->movements($eventId, $line->takings())];
                if ($line instanceof OrderLine) {
                    foreach ($line->takings()->entries() as $taking) {
                        $part = \sprintf('%s|%s', $line->id(), $taking->item?->signature());
                        $units = $sales[$signature][(string) $orderId][$part][0] ?? 0;
                        $sales[$signature][(string) $orderId][$part] = [$units + $taking->quantity, $taking->item];
                    }
                }
            }
        }
        $items = array_map(fn (array $item): StockItem => $this->stock->for(...$item), $asked);
        $this->workOut($items, $removed, $sales, $productIds, array_fill_keys($deletedOrders, true));
    }

    /**
     * @param array<string, StockItem>                                          $items
     * @param array<string, list<Movement>>                                     $removed
     * @param array<string, array<string, array<string, array{int, ?ItemKey}>>> $sales
     * @param list<Ulid>                                                        $productIds
     * @param array<string, true>                                               $deleted
     */
    private function workOut(array $items, array $removed, array $sales, array $productIds, array $deleted): void
    {
        [$lines, $eventIds] = $this->counting($items, $productIds);
        $kept = $this->kept($items, $eventIds, $deleted);
        foreach ($items as $signature => $stock) {
            $returns = array_values(array_filter($stock->lots(), static fn (StockLot $lot): bool => LotOrigin::Return === $lot->origin() && isset($deleted[(string) $lot->sourceId()])));
            $gone = [...$removed[$signature], ...$this->returned($returns, $sales[$signature] ?? [])];
            $worked = new ItemHistory($lines[$signature] ?? [], $stock->onHand())->without($kept[$signature] ?? [], $gone);
            foreach ($worked['lines'] as [$line, $expected, $unexplained]) {
                $line->record($expected, $unexplained);
            }
            $stock->record($worked['onHand'], array_values(array_filter($returns, static fn (StockLot $lot): bool => !$stock->countedAfter($lot->receivedWith()))));
        }
    }

    /**
     * @param list<StockLot>                                     $returns
     * @param array<string, array<string, array{int, ?ItemKey}>> $sales
     *
     * @return list<Movement>
     */
    private function returned(array $returns, array $sales): array
    {
        $movements = [];
        foreach ($returns as $lot) {
            $order = (string) $lot->sourceId();
            $part = array_find_key($sales[$order] ?? [], static fn (array $sold): bool => $sold[0] === $lot->quantity());
            $item = null;
            if (null !== $part) {
                $item = $sales[$order][$part][1];
                unset($sales[$order][$part]);
            }
            $movements[] = new Movement($lot->receivedWith(), $lot->receivedWith(), -$lot->quantity(), $item);
        }

        return $movements;
    }

    /**
     * @param array<string, StockItem> $items
     * @param list<Ulid>               $productIds
     *
     * @return array{array<string, list<StockCheckLine>>, array<string, Ulid>}
     */
    private function counting(array $items, array $productIds): array
    {
        $lines = $eventIds = [];
        foreach ($this->checks->countingProducts($productIds) as $check) {
            foreach ($check->lines() as $line) {
                $signature = new ItemKey($line->productId(), $line->variant())->signature();
                if (isset($items[$signature])) {
                    $lines[$signature][] = $line;
                    $eventIds[(string) $check->eventId()] = $check->eventId();
                }
            }
        }

        return [$lines, $eventIds];
    }

    /**
     * @param array<string, StockItem> $items
     * @param array<string, Ulid>      $eventIds
     * @param array<string, true>      $deleted
     *
     * @return array<string, list<Movement>>
     */
    private function kept(array $items, array $eventIds, array $deleted): array
    {
        $kept = [];
        foreach ($eventIds as $eventId) {
            foreach ($this->placed->placedAt($eventId) as $order) {
                $lines = isset($deleted[(string) $order->id()]) ? [] : [...$order->lines(), ...$order->supplySet()->items()];
                foreach ($lines as $line) {
                    $productId = $line->productId();
                    $signature = null === $productId ? '' : new ItemKey($productId, $line->variant())->signature();
                    if (isset($items[$signature])) {
                        $kept[$signature] = [...$kept[$signature] ?? [], ...$this->movements($eventId, $line->takings())];
                    }
                }
            }
        }

        return $kept;
    }

    private function signature(Product $product, ?string $variant): string
    {
        return new ItemKey($product->id(), $variant)->signature();
    }

    /**
     * @return list<Movement>
     */
    private function movements(?Ulid $eventId, Takings $takings): array
    {
        return array_map(static fn (Taking $taking): Movement => new Movement($taking->takenWith, $taking->countedSince(), $taking->quantity, $taking->item, $eventId), $takings->entries());
    }
}
