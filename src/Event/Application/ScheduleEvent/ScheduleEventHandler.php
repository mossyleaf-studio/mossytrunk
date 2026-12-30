<?php

declare(strict_types=1);

namespace App\Event\Application\ScheduleEvent;

use App\Event\Domain\EventApplication;
use App\Event\Domain\EventAssessment;
use App\Event\Domain\EventRepository;
use App\Event\Domain\EventScheduler;
use App\Event\Domain\EventTerms;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class ScheduleEventHandler
{
    public function __construct(
        private EventRepository $events,
        private EventScheduler $scheduler,
        private Transaction $transaction,
        private ClockInterface $clock,
        private WorkspaceContext $workspace,
    ) {
    }

    public function __invoke(ScheduleEvent $command): Ulid
    {
        $terms = new EventTerms(
            DateRange::fromDates($command->startDate, $command->endDate),
            $command->status,
            $command->approximate,
            EventApplication::of($command->opensOn, $command->closing, $command->closesOn, $command->applicationLink),
            BusinessTime::midnightOf($this->clock->now()),
        );
        $event = $this->scheduler->schedule($this->workspace->current(), $command->name, $command->location, $terms);
        $event->planReadiness($command->readyDaysBefore);
        $event->assess(EventAssessment::of($command->priority, $command->attendance, $command->notes));
        $this->events->add($event);
        $this->transaction->saveChanges();

        return $event->id();
    }
}
