<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class VariantChoiceMissing extends InvalidProduct
{
    public function __construct(string $productName, string $categoryName)
    {
        parent::__construct('product.variant_choice_missing', ['product' => $productName, 'category' => $categoryName]);
    }
}
