<?php

declare(strict_types=1);

namespace App\Event\Application\ScheduleEvent;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Event\Domain\EventScheduler;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

final readonly class ScheduleEventHandler
{
    public function __construct(
        private EventRepository $events,
        private EventScheduler $scheduler,
        private Transaction $transaction,
        private WorkspaceContext $workspace,
    ) {
    }

    public function __invoke(ScheduleEvent $command): Ulid
    {
        $period = DateRange::fromDates($command->startDate, $command->endDate);
        $this->scheduler->ensureFree($period);

        $event = Event::schedule($this->workspace->current(), $command->name, $command->location, $period);
        $event->planReadiness($command->readyDaysBefore);
        $this->events->add($event);
        $this->transaction->commit();

        return $event->id();
    }
}
