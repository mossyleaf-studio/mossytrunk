<?php

declare(strict_types=1);

namespace App\Order\Domain\Exception;

final class OrderAmountTooLarge extends InvalidOrder
{
    public function __construct()
    {
        parent::__construct('order.amount_too_large');
    }
}
