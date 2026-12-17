<?php

declare(strict_types=1);

namespace App\Purchasing\Domain\Exception;

final class PriceGroupTooLong extends InvalidPurchase
{
    public function __construct(int $max)
    {
        parent::__construct('purchasing.price_group_too_long', ['max' => $max]);
    }
}
