<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Shared\Domain\BusinessTime;

final class ReleaseShift
{
    /**
     * @param array<string, string> $starts the day each step left to do started on, by label
     */
    public static function dayKeeping(Release $release, array $starts, int $designs, ?int $restDay, TakenDays $taken): \DateTimeImmutable
    {
        for ($day = $release->releaseDay(null); !self::keeps($release, $day, $starts, $designs, $restDay, $taken); $day = $day->modify('+1 day')) {
        }

        return $day;
    }

    /**
     * @param array<string, string> $starts
     */
    private static function keeps(Release $release, \DateTimeImmutable $day, array $starts, int $designs, ?int $restDay, TakenDays $taken): bool
    {
        foreach (array_reverse(ReleaseSchedule::endingOn($day->modify('-1 day'), $release->steps(), $designs, $restDay, $taken)) as $step) {
            if ($step->done) {
                break;
            }
            if (isset($starts[$step->label]) && BusinessTime::day($step->start) < $starts[$step->label]) {
                return false;
            }
        }

        return true;
    }
}
