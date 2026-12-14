<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Shared\Money;

final readonly class EventAmounts
{
    public function __construct(
        public \DateTimeImmutable $start,
        public Money $expenses,
        public Money $consumedSupplies,
        public Money $donations,
    ) {
    }
}
