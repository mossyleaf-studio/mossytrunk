<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Shared\DateRange;
use Symfony\Component\Uid\Ulid;

interface OrderCounts
{
    public function countOutside(Ulid $eventId, DateRange $period): int;

    public function countWithoutEventOn(Ulid $channelId): int;
}
