<?php

declare(strict_types=1);

namespace App\Product\Application\BatchUpdateProducts;

final readonly class BatchUpdateProducts
{
    /**
     * @param list<string> $productIds
     * @param list<string> $addVariants
     * @param list<string> $removeVariants
     */
    public function __construct(
        public array $productIds,
        public ?int $sellingPriceCents = null,
        public bool $changeCategory = false,
        public ?string $categoryId = null,
        public array $addVariants = [],
        public array $removeVariants = [],
        public ?int $lowStockThreshold = null,
        public ?ChannelPriceChange $channelPrice = null,
        public ?string $priceSinceDay = null,
        public ?string $priceFormat = null,
    ) {
    }
}
