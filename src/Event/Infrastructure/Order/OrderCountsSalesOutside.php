<?php

declare(strict_types=1);

namespace App\Event\Infrastructure\Order;

use App\Event\Domain\SalesOutside;
use App\Order\Domain\OrderCounts;
use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

final readonly class OrderCountsSalesOutside implements SalesOutside
{
    public function __construct(private OrderCounts $orders)
    {
    }

    public function count(Ulid $eventId, DateRange $period): int
    {
        return $this->orders->countOutside($eventId, $period);
    }
}
