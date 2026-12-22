<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class NegativeCommissionPrice extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.negative_price');
    }
}
