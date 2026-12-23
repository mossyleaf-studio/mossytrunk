<?php

declare(strict_types=1);

namespace App\Product\Application\CreateProduct;

use App\Product\Domain\ProductKind;
use App\Stock\Domain\ProductStockSetting;

final readonly class CreateProduct
{
    /**
     * @param list<string>                       $variants
     * @param array<string, array<string, ?int>> $channelPrices cents by channel, by format ('' without formats)
     * @param array<string, int>                 $formatPrices  cents by format
     */
    public function __construct(
        public string $name,
        public ?int $sellingPriceCents,
        public array $variants = [],
        public ?string $categoryId = null,
        public int $lowStockThreshold = ProductStockSetting::DEFAULT_LOW_STOCK_THRESHOLD,
        public ?string $reference = null,
        public array $channelPrices = [],
        public ProductKind $kind = ProductKind::Article,
        public array $formatPrices = [],
    ) {
    }
}
