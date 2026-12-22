<?php

declare(strict_types=1);

namespace App\Order\Application\GetOrder;

use App\Integration\Application\Connectors;
use App\Integration\Application\RefundsAtSource;
use App\Order\Application\OrderEvents;
use App\Order\Domain\OrderRepository;
use App\Sales\Domain\SalesChannelRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private Connectors $connectors,
        private SalesChannelRepository $channels,
        private OrderEvents $events,
        private RefundsAtSource $refundsAtSource,
    ) {
    }

    public function __invoke(string $orderId): OrderView
    {
        $order = $this->orders->get(Ulid::fromString($orderId));

        $channel = null === $order->channelId() ? null : $this->channels->get($order->channelId());

        return OrderView::fromOrder($order, $this->connectors->labelOf($order->source()), $channel?->name(), $this->events->names([$order])[(string) $order->eventId()] ?? null, $this->refundsAtSource->of($order->source()));
    }
}
