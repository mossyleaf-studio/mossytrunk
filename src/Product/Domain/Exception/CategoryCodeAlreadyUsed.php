<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class CategoryCodeAlreadyUsed extends InvalidProduct
{
    public function __construct(string $code)
    {
        parent::__construct('product.category_code_already_used', ['code' => $code]);
    }
}
