<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class EmptyTypeName extends InvalidProduct
{
    public function __construct()
    {
        parent::__construct('product.empty_type_name');
    }
}
