<?php

declare(strict_types=1);

namespace App\Application\Planning\GetEventPreparation;

use App\Application\Planning\PlanningCalendar;
use App\Application\Planning\ReleaseViews;
use App\Application\Planning\RestockViews;
use App\Domain\Event\EventRepository;
use App\Domain\Planning\ReleaseRepository;
use App\Domain\Planning\RestockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetEventPreparationHandler
{
    public function __construct(
        private EventRepository $events,
        private ReleaseRepository $releases,
        private RestockRepository $restocks,
        private PlanningCalendar $calendar,
        private ReleaseViews $releaseViews,
        private RestockViews $restockViews,
    ) {
    }

    public function __invoke(string $eventId): EventPreparationView
    {
        $event = $this->events->get(Ulid::fromString($eventId));
        $day = $this->calendar->today();

        return new EventPreparationView(
            [
                'id' => (string) $event->id(),
                'name' => $event->name(),
                'start' => $event->period()->start()->format('Y-m-d'),
                'end' => $event->period()->end()->format('Y-m-d'),
            ],
            $day->readyByOf($event),
            $day->readyDaysBeforeOf($event),
            $this->releaseViews->of($this->releases->ofEvent($event->id()), $day),
            $this->restockViews->of($this->restocks->ofEvent($event->id()), $day),
        );
    }
}
