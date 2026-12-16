<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

final class UnknownExpense extends InvalidEvent
{
    public function __construct(string $expenseId)
    {
        parent::__construct('event.unknown_expense', ['id' => $expenseId]);
    }
}
