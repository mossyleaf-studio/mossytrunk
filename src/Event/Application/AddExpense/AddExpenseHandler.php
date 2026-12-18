<?php

declare(strict_types=1);

namespace App\Event\Application\AddExpense;

use App\Event\Domain\EventRepository;
use App\Event\Domain\ExpenseSpread;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class AddExpenseHandler
{
    public function __construct(
        private EventRepository $events,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(AddExpense $command): Ulid
    {
        $event = $this->events->get(Ulid::fromString($command->eventId));
        $expense = $event->addExpense($command->label, Money::cents($command->amountCents), $this->clock->now(), ExpenseSpread::of($command->sharedOverEvents, $command->sharedUntil));
        $this->transaction->saveChanges();

        return $expense->id();
    }
}
