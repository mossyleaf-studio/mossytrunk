<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\OrdersNotMergeable;

final class OrderMerge
{
    public function canAbsorb(Order $into, Order $other): bool
    {
        return null === $this->mergeObstacleWith($into, $other);
    }

    public function absorb(Order $into, Order $other, ChannelChargePolicy $charges): void
    {
        $obstacle = $this->mergeObstacleWith($into, $other);
        if (null !== $obstacle) {
            throw new OrdersNotMergeable($obstacle);
        }

        $into->takeIn($other, $charges->chargesOn($into));
    }

    private function mergeObstacleWith(Order $into, Order $other): ?string
    {
        return match (true) {
            $other === $into => 'same_order',
            $into->lifecycle()->isRefunded() || $other->lifecycle()->isRefunded() => 'refunded',
            (string) $into->eventId() !== (string) $other->eventId() => 'different_event',
            $other->source() !== $into->source() => 'different_source',
            (string) $into->channelId() !== (string) $other->channelId() => 'different_channel',
            default => null,
        };
    }
}
