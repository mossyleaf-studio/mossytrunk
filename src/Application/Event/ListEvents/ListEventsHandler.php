<?php

declare(strict_types=1);

namespace App\Application\Event\ListEvents;

use App\Application\Event\EventResults;
use App\Domain\Event\EventRepository;
use App\Domain\Stock\StockCheckRepository;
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

        $results = $this->eventResults->byEvent();
        $today = $this->clock->now();
        $views = [];
        foreach ($this->events->all() as $event) {
            $key = (string) $event->id();
            $views[] = EventSummaryView::of($event, $results[$key], $event->timingOn($today), $unexplained[$key] ?? 0);
        }

        return $views;
    }
}
