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
        $halfDays = HalfDayWalk::backwardFrom(BusinessTime::midnightOf($lastDay), $restDay, $taken);
        $last = BusinessTime::day($lastDay);
        $nextPlaced = $last;
        $schedule = [];
        $left = SearchBound::DAYS;
        foreach (array_reverse($steps) as $step) {
            $halves = self::halves($step, $designs, $left);
            $left -= $halves;
            if (null === $step->pinnedStart && null !== $step->pinnedEnd) {
                $halfDays->endBy(BusinessTime::at($step->pinnedEnd));
            }
            [$start, $end] = $halfDays->take($halves, !$step->waiting);
            $keeps = null !== $step->pinnedStart && null !== $step->pinnedEnd && self::keepsItsDays($step, $halves, $last, $nextPlaced);
            if ($keeps && [BusinessTime::day($start), BusinessTime::day($end)] !== [$step->pinnedStart, $step->pinnedEnd]) {
                [$start, $end] = [BusinessTime::at($step->pinnedStart), BusinessTime::at($step->pinnedEnd)];
                $halfDays->restartBefore($start);
            }
            if (!$step->done) {
                $nextPlaced = $keeps ? $step->pinnedStart : BusinessTime::day($start->modify('-1 day'));
            }
            array_unshift($schedule, new ScheduledStep($step->label, $step->days, $step->perDesign, $step->waiting, $halves / 2, $step->done, $start, $end));
        }

        return $schedule;
    }

    /**
     * @param list<PlannedStep> $steps
     *
     * @return list<ScheduledStep> the steps left to do, one after the other
     */
    public static function startingOn(\DateTimeImmutable $firstDay, array $steps, int $designs, ?int $restDay, TakenDays $taken = new TakenDays()): array
    {
        $halfDays = HalfDayWalk::forwardFrom(BusinessTime::midnightOf($firstDay), $restDay, $taken);
        $schedule = [];
        $left = SearchBound::DAYS;
        foreach ($steps as $step) {
            if (!$step->done) {
                $halves = self::halves($step, $designs, $left);
                $left -= $halves;
                [$start, $end] = $halfDays->take($halves, !$step->waiting);
                $schedule[] = new ScheduledStep($step->label, $step->days, $step->perDesign, $step->waiting, $halves / 2, $step->done, $start, $end);
            }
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

    private static function keepsItsDays(PlannedStep $step, int $halves, string $lastDay, string $nextPlaced): bool
    {
        return $step->done ? $step->pinnedEnd <= $lastDay : $step->placedFor === $lastDay && $step->placedHalves === $halves && $step->pinnedEnd <= $nextPlaced;
    }

    private static function halves(PlannedStep $step, int $designs, int $left): int
    {
        return max(1, min($left, StepDuration::halves($step->days) * ($step->perDesign ? max(1, $designs) : 1)));
    }
}
