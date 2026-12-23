<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Shared\Domain\Money;

final readonly class CatalogueItem
{
    /**
     * @param list<string>         $variants
     * @param array<string, Money> $variantPrices
     */
    public function __construct(
        public string $name,
        public string $category,
        public string $reference,
        public Money $price,
        public array $variants,
        public array $variantPrices = [],
    ) {
    }

    public function priceOf(string $variant): Money
    {
        return $this->variantPrices[$variant] ?? $this->price;
    }
}
