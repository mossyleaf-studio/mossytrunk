<?php

declare(strict_types=1);

namespace App\Fixtures;

use App\Order\Domain\ChannelChargePolicy;
use App\Order\Domain\Order;
use App\Sales\Domain\SalesChannel;

final readonly class ChannelCharges implements ChannelChargePolicy
{
    public function __construct(private SalesChannel $channel)
    {
    }

    public function chargesOn(Order $order): array
    {
        return $this->channel->chargesOn($order->total());
    }
}
