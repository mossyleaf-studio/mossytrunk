<?php

declare(strict_types=1);

namespace App\Order\Domain;

enum OrderStatus: string
{
    case Open = 'open';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';
}
