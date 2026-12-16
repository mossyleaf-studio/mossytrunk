<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class ProductHasNoVariants extends InvalidProduct
{
    public function __construct(string $productName)
    {
        parent::__construct('product.has_no_variants', ['name' => $productName]);
    }
}
