<?php

declare(strict_types=1);

namespace App\Planning\Application\GetEventPreparation;

use App\Event\Domain\EventRepository;
use App\Planning\Application\PlanningCalendar;
use App\Planning\Application\ReleaseViews;
use App\Planning\Application\RestockViews;
use App\Planning\Domain\ReleaseRepository;
use App\Planning\Domain\RestockRepository;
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
