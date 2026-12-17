<?php

declare(strict_types=1);

namespace App\Product\Application\MoveVariant;

use App\Integration\Domain\ExternalItemRepository;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\Product;
use App\Shared\Domain\SellableItem;
use App\Stock\Application\StockKeeper;
use App\Stock\Domain\StockRepository;

final readonly class SalesHistoryMove
{
    public function __construct(
        private OrderRepository $orders,
        private MovedSales $movedSales,
        private StockKeeper $stock,
        private StockRepository $stockItems,
        private ExternalItemRepository $externalItems,
    ) {
    }

    public function __invoke(Product $source, ?string $variant, Product $target, ?string $targetVariant, SellableItem $to): void
    {
        $unitCost = $this->stockItems->find($target->id(), $targetVariant)?->firstPurchaseUnitCost() ?? $target->buyingPrice();

        foreach ($this->orders->selling($source->id()) as $order) {
            $this->movedSales->move($order, $source->id(), $variant, $target, $targetVariant, $unitCost);
        }
        $this->stock->move($source, $variant, $target, $targetVariant);
        foreach ($this->externalItems->linkedTo($source->id()) as $item) {
            $item->relink($source->id(), $variant, $target->id(), $to->variant);
        }
    }
}
