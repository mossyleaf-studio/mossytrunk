<?php

declare(strict_types=1);

namespace App\Event\Application\ReceiveDonation;

use App\Event\Domain\EventRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class ReceiveDonationHandler
{
    public function __construct(
        private EventRepository $events,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ReceiveDonation $command): Ulid
    {
        $event = $this->events->get(Ulid::fromString($command->eventId));
        $donation = $event->receiveDonation($command->label, Money::cents($command->amountCents), $this->clock->now());
        $this->transaction->saveChanges();

        return $donation->id();
    }
}
