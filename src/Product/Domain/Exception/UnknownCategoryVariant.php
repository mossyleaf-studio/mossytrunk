<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class UnknownCategoryVariant extends InvalidProduct
{
    public function __construct(string $categoryName, string $variant)
    {
        parent::__construct('product.unknown_category_variant', ['category' => $categoryName, 'variant' => $variant]);
    }
}
