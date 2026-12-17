<?php

declare(strict_types=1);

namespace App\Integration\Application\SettleCharge;

use App\Shared\Domain\Money;

final readonly class ChargeSettlement
{
    public function __construct(
        public Money $recorded,
        public Money $charged,
    ) {
    }

    public function matches(): bool
    {
        return $this->recorded->equals($this->charged);
    }
}
