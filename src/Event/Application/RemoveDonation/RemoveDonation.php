<?php

declare(strict_types=1);

namespace App\Event\Application\RemoveDonation;

final readonly class RemoveDonation
{
    public function __construct(
        public string $eventId,
        public string $donationId,
    ) {
    }
}
