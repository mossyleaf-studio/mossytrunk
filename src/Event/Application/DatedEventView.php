<?php

declare(strict_types=1);

namespace App\Event\Application;

use App\Event\Domain\Event;

final readonly class DatedEventView
{
    public function __construct(
        public string $id,
        public string $name,
        public string $location,
        public string $startDate,
        public string $endDate,
        public string $status,
        public bool $approximate,
        public ?string $opensOn,
        public string $closing,
        public ?string $closesOn,
        public string $timing,
        public int $priority,
        public ?string $sentOn,
    ) {
    }

    public static function of(Event $event, \DateTimeImmutable $today): self
    {
        return new self(
            (string) $event->id(),
            $event->name(),
            $event->location(),
            $event->period()->start()->format('Y-m-d'),
            $event->period()->end()->format('Y-m-d'),
            $event->status()->value,
            $event->isApproximate(),
            $event->application()->opensOn()?->format('Y-m-d'),
            $event->application()->closing()->value,
            $event->application()->closesOn()?->format('Y-m-d'),
            $event->timingOn($today)->value,
            $event->assessment()->priority,
            $event->sentOn()?->format('Y-m-d'),
        );
    }
}
