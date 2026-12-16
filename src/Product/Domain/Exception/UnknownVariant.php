<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class UnknownVariant extends InvalidProduct
{
    public function __construct(string $productName, string $variant)
    {
        parent::__construct('product.unknown_variant', ['product' => $productName, 'variant' => $variant]);
    }
}
