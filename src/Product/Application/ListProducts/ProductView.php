<?php

declare(strict_types=1);

namespace App\Product\Application\ListProducts;

use App\Design\Application\CollectionLabel;
use App\Product\Domain\ChannelPrice;
use App\Product\Domain\Product;
use App\Product\Domain\SellingPriceChange;
use App\Reporting\Domain\ProductSales;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\ContributionRates;
use App\Stock\Application\ProductStock;
use App\Stock\Application\StockItemView;

final readonly class ProductView
{
    /**
     * @param list<string>                                                                $variants
     * @param list<string>                                                                $activeVariants
     * @param list<string>|null                                                           $designVariants
     * @param list<array{variant: ?string, onHand: int, low: bool, negative: bool}>       $stock
     * @param array<string, int>                                                          $channelPrices
     * @param list<array{format: ?string, price: int, sinceDay: string}>                  $priceHistory
     * @param array{units: int, turnover: int, stockCost: int, urssaf: int, revenue: int} $potential
     * @param list<array{name: string, price: int, channelPrices: array<string, int>}>    $formats
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $name,
        public string $displayName,
        public string $categoryId,
        public string $categoryName,
        public int $sellingPrice,
        public int $buyingPrice,
        public array $variants,
        public int $salesYear,
        public int $unitsSold,
        public int $sales,
        public int $lowStockThreshold,
        public int $onHand,
        public bool $lowStock,
        public bool $negativeStock,
        public int $stockUnitCost,
        public array $stock,
        public array $activeVariants,
        public bool $archived,
        public bool $archivedItself,
        public ?string $collectionId,
        public ?string $collectionName,
        public array $channelPrices,
        public array $priceHistory,
        public string $kind,
        public array $potential,
        public array $formats,
        public ?array $designVariants,
    ) {
    }

    /**
     * @param list<string>|null $designVariants
     */
    public static function fromProduct(Product $product, int $salesYear, ?ProductSales $sales, ProductStock $stock, ?CollectionLabel $collection, ?array $designVariants, ContributionRates $rates): self
    {
        return new self(
            (string) $product->id(),
            $product->reference(),
            $product->name(),
            $product->displayName(),
            (string) $product->category()->id(),
            $product->category()->name(),
            $product->sellingPrice()->amount(),
            $product->buyingPrice()->amount(),
            $product->variants(),
            $salesYear,
            $sales->quantity ?? 0,
            $sales?->sales->amount() ?? 0,
            $stock->lowStockThreshold,
            $stock->onHand,
            $stock->low,
            $stock->negative,
            $stock->unitCost->amount(),
            array_map(static fn (StockItemView $item): array => [
                'variant' => $item->variant,
                'onHand' => $item->onHand,
                'low' => $item->low,
                'negative' => $item->negative,
            ], $stock->items),
            $product->activeVariants(),
            $product->isArchived(),
            $product->isArchivedItself(),
            $collection?->id,
            $collection?->name,
            self::channelPricesOf($product, ''),
            array_map(static fn (SellingPriceChange $change): array => [
                'format' => '' === $change->format() ? null : $change->format(),
                'price' => $change->price()->amount(),
                'sinceDay' => BusinessTime::day($change->since()),
            ], $product->prices()->history()),
            $product->kind()->value,
            $stock->potential->toArray($rates),
            array_map(static fn (string $format): array => [
                'name' => $format,
                'price' => $product->prices()->current($format)->amount(),
                'channelPrices' => self::channelPricesOf($product, $format),
            ], $product->prices()->formats()),
            $designVariants,
        );
    }

    /**
     * @return array<string, int>
     */
    private static function channelPricesOf(Product $product, string $format): array
    {
        $prices = [];
        foreach (array_filter($product->prices()->channelPrices(), static fn (ChannelPrice $price): bool => $price->isFor($format)) as $price) {
            $prices[(string) $price->channelId()] = $price->price()->amount();
        }

        return $prices;
    }
}
