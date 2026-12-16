<?php

declare(strict_types=1);

namespace App\Domain\Planning;

final readonly class EventDays
{
    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $readyBy,
    ) {
    }
}
