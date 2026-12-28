<?php

declare(strict_types=1);

namespace App\Event\Application\ListUnconfirmedEvents;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use Psr\Clock\ClockInterface;

final readonly class ListUnconfirmedEventsHandler
{
    public function __construct(private EventRepository $events, private ClockInterface $clock)
    {
    }

    /**
     * @return list<UnconfirmedEventView>
     */
    public function __invoke(): array
    {
        $today = $this->clock->now();

        return array_map(static fn (Event $event): UnconfirmedEventView => UnconfirmedEventView::of($event, $today), $this->events->unconfirmed());
    }
}
