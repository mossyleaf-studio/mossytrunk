<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class InvalidCategoryCode extends InvalidProduct
{
    public function __construct(string $code)
    {
        parent::__construct('product.invalid_category_code', ['code' => $code]);
    }
}
