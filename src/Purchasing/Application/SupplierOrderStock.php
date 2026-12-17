<?php

declare(strict_types=1);

namespace App\Purchasing\Application;

use App\Order\Application\MissingCosts;
use App\Order\Application\RevisedLotCosts;
use App\Product\Domain\ProductRepository;
use App\Purchasing\Domain\ExchangeRate;
use App\Purchasing\Domain\SupplierOrder;
use App\Shared\Domain\Money;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockRepository;

final readonly class SupplierOrderStock
{
    public function __construct(
        private ProductRepository $products,
        private StockRepository $stock,
        private MissingCosts $missingCosts,
        private RevisedLotCosts $revisedLotCosts,
    ) {
    }

    public function reprice(SupplierOrder $order, ExchangeRate $exchangeRate): void
    {
        $order->priceIn($exchangeRate);
        $this->follow($order);
    }

    public function follow(SupplierOrder $order): void
    {
        $receivedAt = $order->receivedAt();
        if (null === $receivedAt) {
            return;
        }

        $restated = $this->restateLines($order, $receivedAt);
        $this->missingCosts->fill($restated);
        $this->dropUnlistedLots($order, $receivedAt, $restated);
    }

    public function moveInto(SupplierOrder $absorbed, SupplierOrder $order): void
    {
        array_map(static fn (StockItem $item) => $item->moveLotsOf($absorbed->id(), $order->id()), $this->stock->receivedFrom($absorbed->id()));
        $this->follow($order);
    }

    /**
     * @return list<StockItem>
     */
    private function restateLines(SupplierOrder $order, \DateTimeImmutable $receivedAt): array
    {
        $productIds = [];
        foreach ($order->lines() as $line) {
            $productIds[(string) $line->productId()] = $line->productId();
        }
        $products = $this->products->findByIds(array_values($productIds));
        $this->stock->ofProducts(array_values($productIds));
        $restated = [];
        foreach ($order->lines() as $line) {
            $product = $products[(string) $line->productId()] ?? null;
            if (null === $product || !$product->sells($line->variant())) {
                continue;
            }
            $item = $this->stock->for($product, $line->variant());
            $previous = $item->lotFrom($order->id());
            $lot = $item->restate($order->id(), (int) $line->receivedQuantity(), $order->inEuros($line->landedCost()), $receivedAt);
            if (null !== $lot && $item->isLatestPurchase($lot)) {
                $product->bought($lot->unitCost());
            }
            $revision = $previous?->revisedAs($lot);
            if (null !== $revision) {
                $this->revisedLotCosts->follow($item, $revision);
            }
            $restated[] = $item;
        }

        return $restated;
    }

    /**
     * @param list<StockItem> $restated
     */
    private function dropUnlistedLots(SupplierOrder $order, \DateTimeImmutable $receivedAt, array $restated): void
    {
        foreach ($this->stock->receivedFrom($order->id()) as $item) {
            if (!\in_array($item, $restated, true)) {
                $item->restate($order->id(), 0, Money::zero(), $receivedAt);
            }
        }
    }
}
