<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Event\Domain\Exception\OrdersOutsidePeriod;
use App\Event\Domain\Exception\OverlappingEvent;
use App\Event\Domain\Exception\UnconfirmingEventWithActivity;
use App\Identity\Domain\Workspace;
use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

final readonly class EventScheduler
{
    public function __construct(private EventRepository $events, private SalesOutside $salesOutside, private EventActivity $activity)
    {
    }

    public function schedule(Workspace $workspace, string $name, string $location, EventTerms $terms): Event
    {
        $this->ensureFree($terms);
        $event = Event::schedule($workspace, $name, $location, $terms->period);
        $event->reschedule($terms);

        return $event;
    }

    public function reschedule(Event $event, EventTerms $terms): void
    {
        $this->ensureFree($terms, $event->id());
        $this->ensureNothingLost($event, $terms);
        $this->ensureNoSalesOutside($event, $terms->period);
        $event->reschedule($terms);
    }

    private function ensureNothingLost(Event $event, EventTerms $terms): void
    {
        if ($event->isConfirmed() && !$terms->isConfirmed() && $this->activity->exists($event->id())) {
            throw new UnconfirmingEventWithActivity();
        }
    }

    private function ensureNoSalesOutside(Event $event, DateRange $period): void
    {
        $count = $this->salesOutside->count($event->id(), $period);

        if ($count > 0) {
            throw new OrdersOutsidePeriod($count);
        }
    }

    private function ensureFree(EventTerms $terms, ?Ulid $except = null): void
    {
        $overlapping = $terms->isConfirmed() ? $this->events->findOverlapping($terms->period, $except) : null;

        if (null !== $overlapping) {
            throw new OverlappingEvent($overlapping->name());
        }
    }
}
