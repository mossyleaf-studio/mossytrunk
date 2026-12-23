<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class DuplicateCategoryVariant extends InvalidProduct
{
    public function __construct(string $variant)
    {
        parent::__construct('product.duplicate_category_variant', ['variant' => $variant]);
    }
}
