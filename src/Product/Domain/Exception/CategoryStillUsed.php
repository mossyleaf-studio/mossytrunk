<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class CategoryStillUsed extends InvalidProduct
{
    public function __construct(string $categoryName, int $products, int $designs)
    {
        parent::__construct('product.category_still_used', ['category' => $categoryName, 'products' => $products, 'designs' => $designs]);
    }
}
