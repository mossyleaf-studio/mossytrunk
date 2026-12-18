<?php

declare(strict_types=1);

namespace App\Reporting\Application\ListEvents;

use App\Event\Domain\EventRepository;
use App\Reporting\Application\EventResults;
use App\Stock\Domain\StockCheckRepository;
use Psr\Clock\ClockInterface;

final readonly class ListEventsHandler
{
    public function __construct(
        private EventRepository $events,
        private StockCheckRepository $checks,
        private ClockInterface $clock,
        private EventResults $eventResults,
    ) {
    }

    /**
     * @return list<EventSummaryView>
     */
    public function __invoke(): array
    {
        $unexplained = [];
        foreach ($this->checks->withUnexplainedUnits() as $check) {
            $key = (string) $check->eventId();
            $unexplained[$key] = ($unexplained[$key] ?? 0) + $check->unexplainedUnits();
        }

        $events = $this->events->all();
        $results = $this->eventResults->byEvent($events);
        $today = $this->clock->now();
        $views = [];
        foreach ($events as $event) {
            $key = (string) $event->id();
            $views[] = EventSummaryView::of($event, $results[$key], $event->timingOn($today), $unexplained[$key] ?? 0);
        }

        return $views;
    }
}
