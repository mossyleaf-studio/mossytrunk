<?php

declare(strict_types=1);

namespace App\Product\Application\UpdateProduct;

use App\Stock\Domain\ProductStockSetting;

final readonly class UpdateProduct
{
    /**
     * @param list<string>        $variants
     * @param array<string, ?int> $channelPrices
     */
    public function __construct(
        public string $productId,
        public string $name,
        public int $sellingPriceCents,
        public array $variants,
        public ?string $categoryId = null,
        public int $lowStockThreshold = ProductStockSetting::DEFAULT_LOW_STOCK_THRESHOLD,
        public ?string $reference = null,
        public array $channelPrices = [],
    ) {
    }
}
