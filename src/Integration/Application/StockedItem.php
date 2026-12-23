<?php

declare(strict_types=1);

namespace App\Integration\Application;

final readonly class StockedItem
{
    public function __construct(
        public ?string $variant,
        public string $sku,
        public int $available,
        public ?string $format = null,
        public ?string $option = null,
    ) {
    }
}
