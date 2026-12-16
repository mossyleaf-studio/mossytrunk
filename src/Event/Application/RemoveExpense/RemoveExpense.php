<?php

declare(strict_types=1);

namespace App\Event\Application\RemoveExpense;

final readonly class RemoveExpense
{
    public function __construct(
        public string $eventId,
        public string $expenseId,
    ) {
    }
}
