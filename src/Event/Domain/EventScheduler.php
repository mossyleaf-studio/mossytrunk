<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Event\Domain\Exception\OrdersOutsidePeriod;
use App\Event\Domain\Exception\OverlappingEvent;
use App\Identity\Domain\Workspace;
use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

final readonly class EventScheduler
{
    public function __construct(private EventRepository $events, private SalesOutside $salesOutside)
    {
    }

    public function schedule(Workspace $workspace, string $name, string $location, DateRange $period): Event
    {
        $this->ensureFree($period);

        return Event::schedule($workspace, $name, $location, $period);
    }

    public function reschedule(Event $event, DateRange $period): void
    {
        $this->ensureFree($period, $event->id());
        $this->ensureNoSalesOutside($event, $period);
        $event->reschedule($period);
    }

    private function ensureNoSalesOutside(Event $event, DateRange $period): void
    {
        $count = $this->salesOutside->count($event->id(), $period);

        if ($count > 0) {
            throw new OrdersOutsidePeriod($count);
        }
    }

    private function ensureFree(DateRange $period, ?Ulid $except = null): void
    {
        $overlapping = $this->events->findOverlapping($period, $except);

        if (null !== $overlapping) {
            throw new OverlappingEvent($overlapping->name());
        }
    }
}
