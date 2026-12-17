<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

interface SalesOutside
{
    public function count(Ulid $eventId, DateRange $period): int;
}
