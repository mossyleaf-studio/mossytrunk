<?php

declare(strict_types=1);

namespace App\Order\Application\ListMergeCandidates;

use App\Integration\Application\Connectors;
use App\Order\Application\ListOrders\OrderSummaryView;
use App\Order\Application\OrderEvents;
use App\Order\Domain\Order;
use App\Order\Domain\OrderMerge;
use App\Order\Domain\OrderRepository;
use App\Sales\Domain\SalesChannelRepository;
use Symfony\Component\Uid\Ulid;

final readonly class ListMergeCandidatesHandler
{
    public function __construct(
        private OrderRepository $orders,
        private Connectors $connectors,
        private SalesChannelRepository $channels,
        private OrderEvents $events,
        private OrderMerge $merge,
    ) {
    }

    /**
     * @return list<OrderSummaryView>
     */
    public function __invoke(string $orderId): array
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        $eventName = $this->events->names([$order])[(string) $order->eventId()] ?? null;
        $names = [];
        foreach ($this->channels->all() as $channel) {
            $names[$channel->id()->toRfc4122()] = $channel->name();
        }

        return array_values(array_map(
            fn (Order $candidate): OrderSummaryView => OrderSummaryView::fromOrder(
                $candidate,
                $this->connectors->labelOf($candidate->source()),
                null === $candidate->channelId() ? null : $names[$candidate->channelId()->toRfc4122()] ?? null,
                $eventName,
            ),
            array_filter($this->orders->mergeCandidatesOf($order), fn (Order $candidate): bool => $this->merge->canAbsorb($order, $candidate)),
        ));
    }
}
