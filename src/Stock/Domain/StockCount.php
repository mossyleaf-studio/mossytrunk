<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\Money;

final readonly class StockCount
{
    public function __construct(
        public StockItem $item,
        public int $counted,
        public Money $fallbackUnitCost,
    ) {
    }
}
