<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain;

use App\Sales\Domain\Exception\RateAboveHundredPercent;
use App\Sales\Domain\Rate;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\TestCase;

final class RateTest extends TestCase
{
    public function testAFixedRateHasNoUpperBound(): void
    {
        $rate = Rate::of(ChannelCostKind::Fixed, 50_000);

        self::assertSame([ChannelCostKind::Fixed, 50_000], [$rate->kind, $rate->amount]);
    }

    public function testAPercentRateMayReachAHundredPercent(): void
    {
        self::assertSame(10_000, Rate::of(ChannelCostKind::Percent, 10_000)->amount);
    }

    public function testAPercentRateAboveAHundredPercentIsRefused(): void
    {
        DomainExceptions::assertThrown(new RateAboveHundredPercent(), static fn () => Rate::of(ChannelCostKind::Percent, 10_001));
    }

    public function testARateCannotBeNegative(): void
    {
        DomainExceptions::assertThrown(new NegativeAmount('channel_cost'), static fn () => Rate::of(ChannelCostKind::Fixed, -1));
    }
}
