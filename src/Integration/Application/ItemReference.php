<?php

declare(strict_types=1);

namespace App\Integration\Application;

final readonly class ItemReference
{
    public function __construct(
        public string $externalRef,
        public ?string $variation,
        public string $sku,
    ) {
    }
}
