<?php

declare(strict_types=1);

namespace App\Order\Application;

use App\Order\Domain\ChannelChargePolicy;
use App\Order\Domain\Order;
use App\Sales\Domain\SalesChannelRepository;

final readonly class OrderCharges implements ChannelChargePolicy
{
    public function __construct(
        private SalesChannelRepository $channels,
    ) {
    }

    public function chargesOn(Order $order): array
    {
        return null === $order->channelId() ? [] : $this->channels->get($order->channelId())->rates();
    }
}
