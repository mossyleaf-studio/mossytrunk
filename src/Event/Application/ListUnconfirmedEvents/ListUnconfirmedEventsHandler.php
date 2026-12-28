<?php

declare(strict_types=1);

namespace App\Event\Application\ListUnconfirmedEvents;

use App\Event\Application\DatedEventView;
use App\Event\Domain\EventRepository;

final readonly class ListUnconfirmedEventsHandler
{
    public function __construct(private EventRepository $events)
    {
    }

    /**
     * @return list<DatedEventView>
     */
    public function __invoke(): array
    {
        return array_map(DatedEventView::of(...), $this->events->unconfirmed());
    }
}
