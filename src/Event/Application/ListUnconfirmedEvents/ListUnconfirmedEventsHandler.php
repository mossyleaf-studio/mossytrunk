<?php

declare(strict_types=1);

namespace App\Event\Application\ListUnconfirmedEvents;

use App\Event\Domain\EventRepository;

final readonly class ListUnconfirmedEventsHandler
{
    public function __construct(private EventRepository $events)
    {
    }

    /**
     * @return list<UnconfirmedEventView>
     */
    public function __invoke(): array
    {
        return array_map(UnconfirmedEventView::of(...), $this->events->unconfirmed());
    }
}
