<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Order\Domain\ChannelChargePolicy;
use App\Order\Domain\Order;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\ChannelRate;

final class MovingChannel implements ChannelChargePolicy
{
    public function __construct(private int $percentage)
    {
    }

    public function moveTo(int $percentage): void
    {
        $this->percentage = $percentage;
    }

    /**
     * @return list<ChannelRate>
     */
    public function rates(): array
    {
        return [new ChannelRate('Commission', ChannelCostKind::Percent, $this->percentage)];
    }

    public function chargesOn(Order $order): array
    {
        return $this->rates();
    }
}
