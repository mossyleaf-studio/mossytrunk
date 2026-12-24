<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Event\Domain\Event;
use App\Planning\Domain\EventDays;
use App\Planning\Domain\TakenDays;
use App\Shared\Domain\BusinessTime;

final readonly class PlanningDay
{
    public function __construct(
        public \DateTimeImmutable $today,
        public int $readyDaysBefore,
        public ?int $restDay,
        public TakenDays $taken = new TakenDays(),
    ) {
    }

    public function taking(TakenDays $taken): self
    {
        return new self($this->today, $this->readyDaysBefore, $this->restDay, $taken);
    }

    public function readyDaysBeforeOf(Event $event): int
    {
        return $event->readyDaysBefore() ?? $this->readyDaysBefore;
    }

    public function daysOf(Event $event): EventDays
    {
        return new EventDays($event->period()->start(), $event->readyBy($this->readyDaysBefore));
    }

    public function readyByOf(Event $event): string
    {
        return BusinessTime::day($event->readyBy($this->readyDaysBefore));
    }
}
