<?php

declare(strict_types=1);

namespace App\Order\Domain\Exception;

final class OrderRefundedAtSource extends InvalidOrder
{
    public function __construct(string $reference)
    {
        parent::__construct('order.refunded_at_source', ['reference' => $reference]);
    }
}
