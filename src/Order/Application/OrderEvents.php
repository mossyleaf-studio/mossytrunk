<?php

declare(strict_types=1);

namespace App\Order\Application;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Order\Domain\Order;

final readonly class OrderEvents
{
    public function __construct(private EventRepository $events)
    {
    }

    /**
     * @param list<Order> $orders
     *
     * @return array<string, string>
     */
    public function names(array $orders): array
    {
        $ids = [];
        foreach ($orders as $order) {
            if (null !== $order->eventId()) {
                $ids[(string) $order->eventId()] = $order->eventId();
            }
        }

        return array_map(static fn (Event $event): string => $event->name(), $this->events->findByIds(array_values($ids)));
    }
}
