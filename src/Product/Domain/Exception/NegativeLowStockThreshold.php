<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class NegativeLowStockThreshold extends InvalidProduct
{
    public function __construct()
    {
        parent::__construct('product.negative_low_stock_threshold');
    }
}
