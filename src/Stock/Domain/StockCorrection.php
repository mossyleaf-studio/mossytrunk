<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\Money;

final readonly class StockCorrection
{
    public function __construct(
        public int $expected,
        public int $counted,
        public Money $lossCost,
    ) {
    }

    public function missing(): int
    {
        return max(0, $this->expected - $this->counted);
    }
}
