<?php

declare(strict_types=1);

namespace App\Application\Order;

use App\Domain\Event\Event;
use App\Domain\Event\EventRepository;
use App\Domain\Order\Order;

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
