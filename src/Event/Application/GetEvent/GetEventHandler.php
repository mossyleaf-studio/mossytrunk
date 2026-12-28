<?php

declare(strict_types=1);

namespace App\Event\Application\GetEvent;

use App\Event\Domain\EventRepository;
use App\Event\Domain\ExpenseShares;
use App\Planning\Application\PlanningCalendar;
use Symfony\Component\Uid\Ulid;

final readonly class GetEventHandler
{
    public function __construct(
        private EventRepository $events,
        private PlanningCalendar $calendar,
    ) {
    }

    public function __invoke(string $eventId): EventView
    {
        $event = $this->events->get(Ulid::fromString($eventId));
        $day = $this->calendar->today();

        return EventView::fromEvent($event, $event->timingOn($day->today), ExpenseShares::among($event->isConfirmed() ? $this->events->all() : [$event]), $day->readyByOf($event));
    }
}
