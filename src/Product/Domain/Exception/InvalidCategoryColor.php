<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class InvalidCategoryColor extends InvalidProduct
{
    public function __construct(string $color)
    {
        parent::__construct('product.invalid_category_color', ['color' => $color]);
    }
}
