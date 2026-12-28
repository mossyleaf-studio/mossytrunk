<?php

declare(strict_types=1);

namespace App\Order\Application\ListOrdersToCheck;

use App\Event\Domain\ConfirmedEvents;
use Symfony\Component\Uid\Ulid;

final readonly class ListOrdersToCheckHandler
{
    public function __construct(
        private ConfirmedEvents $confirmedEvents,
        private OrdersToCheck $orders,
    ) {
    }

    /**
     * @return list<OrderToCheckView>
     */
    public function __invoke(string $eventId): array
    {
        return $this->orders->ofEvent($this->confirmedEvents->get(Ulid::fromString($eventId))->id());
    }
}
