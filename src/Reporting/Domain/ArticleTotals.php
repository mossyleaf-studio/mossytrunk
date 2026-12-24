<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\Money;

final readonly class ArticleTotals
{
    public function __construct(
        public int $orders,
        public Money $gross,
        public Money $revenue,
        public Money $cost,
        public Money $unknownCostRevenue,
    ) {
    }

    public function discount(): Money
    {
        return $this->gross->subtract($this->revenue);
    }

    public function margin(): Money
    {
        return $this->revenue->subtract($this->cost);
    }
}
