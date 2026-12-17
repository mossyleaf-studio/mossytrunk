<?php

declare(strict_types=1);

namespace App\Sales\Domain\Exception;

final class RateAboveHundredPercent extends InvalidSalesChannel
{
    public function __construct()
    {
        parent::__construct('sales.rate_above_hundred_percent');
    }
}
