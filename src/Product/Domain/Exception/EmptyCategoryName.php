<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class EmptyCategoryName extends InvalidProduct
{
    public function __construct()
    {
        parent::__construct('product.empty_category_name');
    }
}
