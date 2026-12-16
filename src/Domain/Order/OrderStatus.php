<?php

declare(strict_types=1);

namespace App\Domain\Order;

enum OrderStatus
{
    case Open;
    case Refunded;
    case Cancelled;
}
