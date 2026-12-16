<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class LastPriceKept extends InvalidProduct
{
    public function __construct()
    {
        parent::__construct('product.last_price_kept');
    }
}
