<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class EmptyProductName extends InvalidProduct
{
    public function __construct()
    {
        parent::__construct('product.empty_name');
    }
}
