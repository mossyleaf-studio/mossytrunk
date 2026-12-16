<?php

declare(strict_types=1);

namespace App\Fixtures;

use App\Domain\Order\ChannelChargePolicy;
use App\Domain\Order\Order;
use App\Domain\Sales\SalesChannel;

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
