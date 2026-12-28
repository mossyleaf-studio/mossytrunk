<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

interface EventRepository
{
    public function add(Event $event): void;

    public function get(Ulid $id): Event;

    /**
     * @param list<Ulid> $ids
     *
     * @return array<string, Event>
     */
    public function findByIds(array $ids): array;

    public function findCovering(\DateTimeImmutable $moment): ?Event;

    public function findOverlapping(DateRange $period, ?Ulid $except = null): ?Event;

    /**
     * @return list<Event>
     */
    public function all(): array;

    /**
     * @return list<Event>
     */
    public function notOverOn(\DateTimeImmutable $today): array;

    /**
     * @return list<Event>
     */
    public function unconfirmed(): array;

    /**
     * @return list<Event>
     */
    public function forCalendar(): array;
}
