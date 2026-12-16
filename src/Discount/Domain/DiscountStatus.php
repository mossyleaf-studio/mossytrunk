<?php

declare(strict_types=1);

namespace App\Discount\Domain;

enum DiscountStatus: string
{
    case Running = 'running';
    case Upcoming = 'upcoming';
    case Expired = 'expired';
}
