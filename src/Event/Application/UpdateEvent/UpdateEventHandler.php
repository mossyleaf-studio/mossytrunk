<?php

declare(strict_types=1);

namespace App\Event\Application\UpdateEvent;

use App\Event\Domain\EventApplication;
use App\Event\Domain\EventAssessment;
use App\Event\Domain\EventRepository;
use App\Event\Domain\EventScheduler;
use App\Event\Domain\EventTerms;
use App\Shared\Application\Transaction;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateEventHandler
{
    public function __construct(
        private EventRepository $events,
        private EventScheduler $scheduler,
        private Transaction $transaction,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(UpdateEvent $command): void
    {
        $event = $this->events->get(Ulid::fromString($command->eventId));
        $terms = new EventTerms(
            DateRange::fromDates($command->startDate, $command->endDate),
            $command->status,
            $command->approximate,
            EventApplication::of($command->opensOn, $command->closing, $command->closesOn, $command->applicationLink),
            BusinessTime::midnightOf($this->clock->now()),
        );

        $event->describe($command->name, $command->location);
        $this->scheduler->reschedule($event, $terms);
        $event->planReadiness($command->readyDaysBefore);
        $event->assess(EventAssessment::of($command->priority, $command->attendance, $command->notes));
        $this->transaction->saveChanges();
    }
}
