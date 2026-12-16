<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class VariantInUse extends InvalidProduct
{
    public function __construct(string $variant)
    {
        parent::__construct('product.variant_in_use', ['variant' => $variant]);
    }
}
