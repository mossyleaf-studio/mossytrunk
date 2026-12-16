<?php

declare(strict_types=1);

namespace App\Reporting\Infrastructure\Persistence\Doctrine;

use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;

final class SalePeriodBounds
{
    /**
     * @return array{\DateTimeImmutable, \DateTimeImmutable}
     */
    public static function of(DateRange $period): array
    {
        return [
            BusinessTime::at($period->start()->format('Y-m-d')),
            BusinessTime::at($period->end()->format('Y-m-d').' +1 day'),
        ];
    }
}
