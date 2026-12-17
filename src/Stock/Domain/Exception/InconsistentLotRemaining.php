<?php

declare(strict_types=1);

namespace App\Stock\Domain\Exception;

final class InconsistentLotRemaining extends InvalidStock
{
    public function __construct()
    {
        parent::__construct('stock.inconsistent_lot_remaining');
    }
}
