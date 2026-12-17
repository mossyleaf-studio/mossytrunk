<?php

declare(strict_types=1);

namespace App\Sales\Domain;

use App\Sales\Domain\Exception\RateAboveHundredPercent;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\Exception\NegativeAmount;

final readonly class Rate
{
    private const int HUNDRED_PERCENT = 10_000;

    private function __construct(
        public ChannelCostKind $kind,
        public int $amount,
    ) {
    }

    public static function of(ChannelCostKind $kind, int $amount): self
    {
        if ($amount < 0) {
            throw new NegativeAmount('channel_cost');
        }
        if (ChannelCostKind::Percent === $kind && $amount > self::HUNDRED_PERCENT) {
            throw new RateAboveHundredPercent();
        }

        return new self($kind, $amount);
    }
}
