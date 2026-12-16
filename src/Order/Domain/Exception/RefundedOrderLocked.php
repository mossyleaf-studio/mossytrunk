<?php

declare(strict_types=1);

namespace App\Order\Domain\Exception;

final class RefundedOrderLocked extends InvalidOrder
{
    public function __construct(string $reference)
    {
        parent::__construct('order.refunded_locked', ['reference' => $reference]);
    }
}
