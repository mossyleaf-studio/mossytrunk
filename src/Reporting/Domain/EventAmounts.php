<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\Money;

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
