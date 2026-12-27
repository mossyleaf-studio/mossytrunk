<?php

declare(strict_types=1);

namespace App\Product\Application\ListProductChoices;

final readonly class ProductChoice
{
    /**
     * @param list<string>                                                             $variants
     * @param list<string>                                                             $activeVariants
     * @param array<string, int>                                                       $channelPrices
     * @param list<array{name: string, price: int, channelPrices: array<string, int>}> $formats
     * @param list<array{format: ?string, price: int, sinceDay: string}>               $priceHistory
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $displayName,
        public string $categoryId,
        public string $categoryName,
        public string $kind,
        public bool $archived,
        public array $variants,
        public array $activeVariants,
        public ?string $collectionId,
        public ?string $collectionName,
        public int $sellingPrice,
        public array $channelPrices,
        public array $formats,
        public array $priceHistory,
    ) {
    }
}
