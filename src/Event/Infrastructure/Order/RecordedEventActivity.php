<?php

declare(strict_types=1);

namespace App\Event\Infrastructure\Order;

use App\Event\Domain\EventActivity;
use App\Order\Domain\OrderCounts;
use App\Stock\Domain\StockCheckRepository;
use Symfony\Component\Uid\Ulid;

final readonly class RecordedEventActivity implements EventActivity
{
    public function __construct(private OrderCounts $orders, private StockCheckRepository $checks)
    {
    }

    public function exists(Ulid $eventId): bool
    {
        return $this->orders->countOfEvent($eventId) > 0 || [] !== $this->checks->ofEvent($eventId);
    }
}
