<?php

declare(strict_types=1);

namespace App\Order\Application\PlaceOrder;

use App\Event\Domain\ConfirmedEvents;
use App\Event\Domain\EventRepository;
use App\Order\Application\OrderPlacement;
use App\Order\Domain\Exception\NoEventOnOrderDate;
use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class PlaceOrderHandler
{
    public function __construct(
        private EventRepository $events,
        private ConfirmedEvents $confirmedEvents,
        private OrderRepository $orders,
        private OrderPlacement $placement,
        private Transaction $transaction,
        private SalesChannelRepository $channels,
    ) {
    }

    public function __invoke(PlaceOrder $command): Order
    {
        $channel = null === $command->channelId ? $this->channels->main() : $this->channels->get(Ulid::fromString($command->channelId));
        $event = match (true) {
            null !== $command->eventId => $this->confirmedEvents->get(Ulid::fromString($command->eventId)),
            $channel->acceptsOrderWithoutEvent() => null,
            default => $this->events->findCovering($command->placedAt) ?? throw new NoEventOnOrderDate($command->placedAt),
        };

        $order = $this->placement->manual($command, $channel, $event);
        $this->orders->add($order);
        $this->transaction->saveChanges();

        return $order;
    }
}
