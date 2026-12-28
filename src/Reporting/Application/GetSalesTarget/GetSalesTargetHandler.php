<?php

declare(strict_types=1);

namespace App\Reporting\Application\GetSalesTarget;

use App\Event\Domain\ConfirmedEvents;
use App\Event\Domain\EventRepository;
use App\Event\Domain\EventTiming;
use App\Reporting\Application\EventResults;
use App\Reporting\Domain\SalesTarget;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class GetSalesTargetHandler
{
    public function __construct(
        private EventRepository $events,
        private ConfirmedEvents $confirmedEvents,
        private EventResults $eventResults,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $eventId): SalesTargetView
    {
        $event = $this->confirmedEvents->get(Ulid::fromString($eventId));
        $events = $this->events->all();
        $results = $this->eventResults->byEvent($events);
        $today = $this->clock->now();

        $pastEvents = [];
        foreach ($events as $past) {
            if (EventTiming::Past !== $past->timingOn($today)) {
                continue;
            }
            $pastEvents[] = ['figures' => $results[(string) $past->id()], 'days' => $past->period()->days()];
        }

        $sold = $results[(string) $event->id()]->turnover;

        return SalesTargetView::of(SalesTarget::of($results[(string) $event->id()]->expenses, $event->period()->days(), $pastEvents, $this->eventResults->rates($event), $sold, $event->period()->daysLeftOn($today)));
    }
}
