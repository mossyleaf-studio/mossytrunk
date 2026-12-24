<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Shared\Domain\BusinessTime;

final class ReleaseSchedule
{
    /**
     * @param list<PlannedStep> $steps
     *
     * @return list<ScheduledStep>
     */
    public static function endingOn(\DateTimeImmutable $lastDay, array $steps, int $designs, ?int $restDay, TakenDays $taken = new TakenDays()): array
    {
        $halfDays = new BackwardHalfDays(BusinessTime::midnightOf($lastDay), $restDay, $taken);
        $schedule = [];
        foreach (array_reverse($steps) as $step) {
            $halves = StepDuration::halves($step->days) * ($step->perDesign ? max(1, $designs) : 1);
            if (null === $step->pinnedStart && null !== $step->pinnedEnd) {
                $halfDays->endBy(BusinessTime::at($step->pinnedEnd));
            }
            [$start, $end] = $halfDays->take($halves, !$step->waiting);
            if (null !== $step->pinnedStart && null !== $step->pinnedEnd && $step->pinnedEnd <= BusinessTime::day($lastDay) && [BusinessTime::day($start), BusinessTime::day($end)] !== [$step->pinnedStart, $step->pinnedEnd]) {
                [$start, $end] = [BusinessTime::at($step->pinnedStart), BusinessTime::at($step->pinnedEnd)];
                $halfDays->restartBefore($start);
            }
            array_unshift($schedule, new ScheduledStep($step->label, $step->days, $step->perDesign, $step->waiting, $halves / 2, $step->done, $start, $end));
        }

        return $schedule;
    }

    /**
     * @param list<ScheduledStep> $schedule
     * @param list<ScheduledStep> $unhindered the same steps without any commission
     */
    public static function noLongerFits(array $schedule, array $unhindered, \DateTimeImmutable $today): bool
    {
        $day = BusinessTime::day($today);
        foreach ($schedule as $index => $step) {
            if (!$step->done) {
                return BusinessTime::day($step->start) < min($day, BusinessTime::day($unhindered[$index]->start));
            }
        }

        return false;
    }
}
