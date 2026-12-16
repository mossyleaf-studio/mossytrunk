<?php

declare(strict_types=1);

namespace App\Reporting\Application;

use App\Reporting\Domain\Analysis\EventUnits;
use App\Reporting\Domain\Analysis\SellingDay;
use App\Shared\Domain\DateRange;

interface SalesCalendar
{
    /**
     * @return list<SellingDay>
     */
    public function days(DateRange $period): array;

    /**
     * @return list<EventUnits>
     */
    public function unitsByEvent(DateRange $period): array;
}
