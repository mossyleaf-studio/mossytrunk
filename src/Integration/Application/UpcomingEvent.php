<?php

declare(strict_types=1);

namespace App\Integration\Application;

final readonly class UpcomingEvent
{
    public function __construct(
        public string $id,
        public string $name,
        public string $place,
        public string $startsOn,
        public string $endsOn,
    ) {
    }
}
