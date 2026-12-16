<?php

declare(strict_types=1);

namespace App\Order\Domain;

final readonly class NoChannelCharges implements ChannelChargePolicy
{
    public function chargesOn(Order $order): array
    {
        return [];
    }
}
