<?php

declare(strict_types=1);

namespace App\Sales\Application\UpdateChannel;

use App\Order\Domain\OrderCounts;
use App\Sales\Application\ChannelAvailability;
use App\Sales\Domain\ChannelKind;
use App\Sales\Domain\Exception\ChannelHasOrdersWithoutEvent;
use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\OptionalText;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateChannelHandler
{
    public function __construct(
        private SalesChannelRepository $channels,
        private ChannelAvailability $availability,
        private OrderCounts $orders,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $channelId, string $name, ChannelKind $kind, ?string $service): void
    {
        $service = OptionalText::of($service);
        $channel = $this->channels->get(Ulid::fromString($channelId));
        $this->availability->assertNameFree($name, $channel);
        $this->availability->assertServiceFree($service, $channel);

        $channel->rename($name);
        $channel->linkTo($service);
        $this->changeKind($channel, $kind);
        $this->transaction->saveChanges();
    }

    private function changeKind(SalesChannel $channel, ChannelKind $kind): void
    {
        $channel->changeKind($kind);
        if ($channel->acceptsOrderWithoutEvent()) {
            return;
        }

        $withoutEvent = $this->orders->countWithoutEventOn($channel->id());
        if ($withoutEvent > 0) {
            throw new ChannelHasOrdersWithoutEvent($channel->name(), $withoutEvent);
        }
    }
}
