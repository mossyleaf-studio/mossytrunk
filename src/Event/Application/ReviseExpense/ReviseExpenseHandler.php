<?php

declare(strict_types=1);

namespace App\Event\Application\ReviseExpense;

use App\Event\Domain\EventRepository;
use App\Event\Domain\ExpenseSpread;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class ReviseExpenseHandler
{
    public function __construct(
        private EventRepository $events,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ReviseExpense $command): void
    {
        $this->events->get(Ulid::fromString($command->eventId))
            ->reviseExpense(Ulid::fromString($command->expenseId), $command->label, Money::cents($command->amountCents), ExpenseSpread::of($command->sharedOverEvents, $command->sharedUntil));

        $this->transaction->saveChanges();
    }
}
