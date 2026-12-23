<?php

declare(strict_types=1);

namespace App\Product\Application\CreateProduct;

use App\Product\Domain\ProductKind;
use App\Stock\Domain\ProductStockSetting;

final readonly class CreateProduct
{
    /**
     * @param list<string>        $variants
     * @param array<string, ?int> $channelPrices
     */
    public function __construct(
        public string $name,
        public int $sellingPriceCents,
        public array $variants = [],
        public ?string $categoryId = null,
        public int $lowStockThreshold = ProductStockSetting::DEFAULT_LOW_STOCK_THRESHOLD,
        public ?string $reference = null,
        public array $channelPrices = [],
        public ProductKind $kind = ProductKind::Article,
    ) {
    }
}
