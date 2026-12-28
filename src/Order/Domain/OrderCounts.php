<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

interface OrderCounts
{
    public function countOfEvent(Ulid $eventId): int;

    public function countOutside(Ulid $eventId, DateRange $period): int;

    public function countWithoutEventOn(Ulid $channelId): int;
}
