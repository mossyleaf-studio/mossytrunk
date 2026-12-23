<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Api;

final readonly class ProductPagePayload
{
    public function __construct(
        public bool $newProductPage,
    ) {
    }
}
