<?php

declare(strict_types=1);

namespace App\Stock\Domain\Exception;

final class EmptyStockCheck extends InvalidStock
{
    public function __construct()
    {
        parent::__construct('stock.empty_stock_check');
    }
}
