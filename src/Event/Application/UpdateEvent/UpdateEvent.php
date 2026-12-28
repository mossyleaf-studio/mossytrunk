<?php

declare(strict_types=1);

namespace App\Event\Application\UpdateEvent;

use App\Event\Domain\ApplicationClosing;
use App\Event\Domain\EventStatus;

final readonly class UpdateEvent
{
    public function __construct(
        public string $eventId,
        public string $name,
        public string $location,
        public \DateTimeImmutable $startDate,
        public \DateTimeImmutable $endDate,
        public ?int $readyDaysBefore = null,
        public EventStatus $status = EventStatus::Confirmed,
        public bool $approximate = false,
        public ?\DateTimeImmutable $opensOn = null,
        public ApplicationClosing $closing = ApplicationClosing::NotAnnounced,
        public ?\DateTimeImmutable $closesOn = null,
        public ?string $applicationLink = null,
        public int $priority = 0,
        public ?int $attendance = null,
        public ?string $notes = null,
    ) {
    }
}
