<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Product\Domain\Product;
use App\Reporting\Domain\ReportedProduct;
use App\Reporting\Domain\ReportedStock;
use App\Reporting\Domain\StockPotential;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;
use App\Stock\Domain\StockItem;

final readonly class ProductStock
{
    /**
     * @param list<StockItemView> $items
     */
    public function __construct(
        public array $items,
        public int $onHand,
        public bool $low,
        public bool $negative,
        public Money $unitCost,
        public StockPotential $potential,
        public int $lowStockThreshold,
    ) {
    }

    /**
     * @param list<StockItem> $stockItems
     */
    public static function of(Product $product, array $stockItems, int $lowStockThreshold): self
    {
        $items = [];
        $value = Money::zero();
        $units = 0;
        foreach ($product->hasVariants() ? $product->variants() : [null] as $variant) {
            $stockItem = array_find($stockItems, static fn (StockItem $item): bool => VariantLabel::same($item->variant(), $variant));
            $items[] = StockItemView::of($variant, $stockItem, $lowStockThreshold);
            if (null !== $stockItem && $stockItem->onHand() > 0) {
                $value = $value->add($stockItem->remainingValue());
                $units += $stockItem->onHand();
            }
        }

        return new self(
            $items,
            array_sum(array_map(static fn (StockItemView $item): int => $item->onHand, $items)),
            array_any($items, static fn (StockItemView $item): bool => $item->low),
            array_any($items, static fn (StockItemView $item): bool => $item->negative),
            0 === $units || $value->isZero() ? $product->buyingPrice() : $value->prorate(1, $units),
            StockPotential::of(self::reported($product, $stockItems)),
            $lowStockThreshold,
        );
    }

    /**
     * @param list<StockItem> $stockItems
     */
    private static function reported(Product $product, array $stockItems): ReportedProduct
    {
        return new ReportedProduct(
            $product->id(),
            $product->displayName(),
            $product->category()->id(),
            $product->category()->name(),
            $product->isSupply(),
            $product->isArchived(),
            array_map(static fn (StockItem $item): ReportedStock => new ReportedStock($product->sells($item->variant()), $item->onHand(), $item->remainingValue(), ($item->lots()[0] ?? null)?->receivedAt(), $product->prices()->current($item->variant())), $stockItems),
        );
    }
}
