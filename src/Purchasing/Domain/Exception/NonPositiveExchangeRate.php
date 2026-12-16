<?php

declare(strict_types=1);

namespace App\Purchasing\Domain\Exception;

final class NonPositiveExchangeRate extends InvalidPurchase
{
    public function __construct()
    {
        parent::__construct('purchasing.non_positive_exchange_rate');
    }
}
