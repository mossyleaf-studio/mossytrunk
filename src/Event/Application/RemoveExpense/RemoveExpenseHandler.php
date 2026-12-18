<?php

declare(strict_types=1);

namespace App\Event\Application\RemoveExpense;

use App\Event\Domain\EventRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class RemoveExpenseHandler
{
    public function __construct(
        private EventRepository $events,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(RemoveExpense $command): void
    {
        $event = $this->events->get(Ulid::fromString($command->eventId));
        $event->removeExpense(Ulid::fromString($command->expenseId));
        $this->transaction->saveChanges();
    }
}
