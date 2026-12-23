<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Shared\Domain\Money;

final readonly class StockedItem
{
    public function __construct(
        public ?string $variant,
        public string $sku,
        public int $available,
        public Money $price,
        public ?string $format = null,
        public ?string $option = null,
    ) {
    }
}
