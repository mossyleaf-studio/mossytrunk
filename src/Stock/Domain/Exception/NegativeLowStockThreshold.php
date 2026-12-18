<?php

declare(strict_types=1);

namespace App\Stock\Domain\Exception;

final class NegativeLowStockThreshold extends InvalidStock
{
    public function __construct()
    {
        parent::__construct('product.negative_low_stock_threshold');
    }
}
