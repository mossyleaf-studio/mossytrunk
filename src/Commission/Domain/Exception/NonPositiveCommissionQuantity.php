<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class NonPositiveCommissionQuantity extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.non_positive_quantity');
    }
}
