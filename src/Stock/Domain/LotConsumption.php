<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\Money;

final readonly class LotConsumption
{
    public function __construct(
        public int $quantity,
        public Money $cost,
    ) {
    }
}
