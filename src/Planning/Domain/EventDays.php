<?php

declare(strict_types=1);

namespace App\Planning\Domain;

final readonly class EventDays
{
    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $readyBy,
    ) {
    }
}
