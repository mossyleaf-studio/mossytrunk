<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Shared\Domain\Money;

final readonly class ExpenseShare
{
    public function __construct(
        public Expense $expense,
        public Money $amount,
        public int $sharedBy,
    ) {
    }
}
