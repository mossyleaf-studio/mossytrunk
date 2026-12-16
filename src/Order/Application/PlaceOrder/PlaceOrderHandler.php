<?php

declare(strict_types=1);

namespace App\Order\Application\PlaceOrder;

use App\Event\Domain\EventRepository;
use App\Order\Application\OrderCharges;
use App\Order\Application\OrderPricing;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\Exception\NoEventOnOrderDate;
use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Reference\Application\ReferenceGenerator;
use App\Reference\Domain\ReferenceKind;
use App\Reference\Domain\ReferenceSubject;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use App\Stock\Application\StockKeeper;
use Symfony\Component\Uid\Ulid;

final readonly class PlaceOrderHandler
{
    public function __construct(
        private EventRepository $events,
        private OrderRepository $orders,
        private OrderPricing $pricing,
        private StockKeeper $stock,
        private ReferenceGenerator $references,
        private Transaction $transaction,
        private SalesChannelRepository $channels,
        private OrderCharges $charges,
    ) {
    }

    public function __invoke(PlaceOrder $command): Order
    {
        $channel = null === $command->channelId ? $this->channels->main() : $this->channels->get(Ulid::fromString($command->channelId));
        $event = match (true) {
            null !== $command->eventId => $this->events->get(Ulid::fromString($command->eventId)),
            $channel->acceptsOrderWithoutEvent() => null,
            default => $this->events->findCovering($command->placedAt) ?? throw new NoEventOnOrderDate($command->placedAt),
        };

        $items = $this->stock->withdraw($event?->id(), $this->pricing->items($command->lines, $command->placedAt, $channel));
        $reference = $this->references->next(ReferenceKind::Order, ReferenceSubject::at($command->placedAt));
        $discounts = $this->pricing->discounts($items, $command->placedAt, null, $command->discountRuleIds);
        $basket = new Basket($items, $discounts);
        $order = null === $event
            ? Order::placeOn($reference, $channel->id(), $channel->workspace(), $command->placedAt, $basket, $this->charges)
            : Order::place($reference, $event->workspace(), new EventReference($event->id(), $event->name(), $event->period()), $command->placedAt, $basket, $channel->id(), $this->charges);
        $order->annotate($command->note);

        $this->orders->add($order);
        $this->transaction->commit();

        return $order;
    }
}
