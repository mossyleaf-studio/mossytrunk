<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Event\Domain\Exception\OverlappingEvent;
use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

final readonly class EventScheduler
{
    public function __construct(private EventRepository $events)
    {
    }

    public function ensureFree(DateRange $period, ?Ulid $except = null): void
    {
        $overlapping = $this->events->findOverlapping($period, $except);

        if (null !== $overlapping) {
            throw new OverlappingEvent($overlapping->name());
        }
    }
}
