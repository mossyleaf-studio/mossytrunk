<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Event\Domain\Exception\EventNotConfirmed;
use Symfony\Component\Uid\Ulid;

final readonly class ConfirmedEvents
{
    public function __construct(private EventRepository $events)
    {
    }

    public function get(Ulid $id): Event
    {
        $event = $this->events->get($id);

        return $event->isConfirmed() ? $event : throw new EventNotConfirmed();
    }
}
