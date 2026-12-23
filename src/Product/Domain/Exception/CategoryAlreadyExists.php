<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class CategoryAlreadyExists extends InvalidProduct
{
    public function __construct(string $name)
    {
        parent::__construct('product.category_already_exists', ['name' => $name]);
    }
}
