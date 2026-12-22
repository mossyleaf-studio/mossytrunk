<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Shared\Domain\Money;

final readonly class StockedProduct
{
    /**
     * @param list<StockedItem> $items
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $name,
        public StockedCategory $category,
        public string $displayName,
        public Money $price,
        public array $items,
        public ?StockedCollection $collection = null,
    ) {
    }
}
