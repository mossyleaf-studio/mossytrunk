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
     * @param list<array{?Ulid, OrderLine|OrderSupply}> $taken
     * @param list<Ulid>                                $deletedOrders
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

        $items = $removed = [];
        foreach ($taken as [$eventId, $line]) {
            $productId = $line->productId();
            $product = null === $productId ? null : $this->products->find($productId);
            if (null !== $product && $product->sells($line->variant())) {
                $signature = $this->signature($product, $line->variant());
                $items[$signature] ??= $this->stock->for($product, $line->variant());
                $removed[$signature] = [...$removed[$signature] ?? [], ...$this->movements($eventId, $line->takings())];
            }
        }
        $this->workOut($items, $removed, $productIds, array_fill_keys(array_map(\strval(...), $deletedOrders), true));
    }

    /**
     * @param array<string, StockItem>      $items
     * @param array<string, list<Movement>> $removed
     * @param list<Ulid>                    $productIds
     * @param array<string, true>           $deleted
     */
    private function workOut(array $items, array $removed, array $productIds, array $deleted): void
    {
        [$lines, $eventIds] = $this->counting($items, $productIds);
        $kept = $this->kept($items, $eventIds, $deleted);
        foreach ($items as $signature => $stock) {
            $erased = [];
            $gone = $removed[$signature];
            foreach ($stock->lots() as $lot) {
                if (LotOrigin::Return !== $lot->origin() || !isset($deleted[(string) $lot->sourceId()])) {
                    continue;
                }
                $gone[] = new Movement($lot->receivedWith(), $lot->receivedWith(), -$lot->quantity());
                if (!$stock->countedAfter($lot->receivedWith())) {
                    $erased[] = $lot;
                }
            }
            $worked = new ItemHistory($lines[$signature] ?? [], $stock->onHand())->without($kept[$signature] ?? [], $gone);
            foreach ($worked['lines'] as [$line, $expected, $unexplained]) {
                $line->record($expected, $unexplained);
            }
            $stock->record($worked['onHand'], $erased);
        }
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
