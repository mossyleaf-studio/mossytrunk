<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use App\Domain\Shared\BusinessTime;

final class ReleaseSchedule
{
    /**
     * @param list<array{label: string, days: int|float, perDesign: bool, waiting: bool, done: bool}> $steps
     *
     * @return list<ScheduledStep>
     */
    public static function endingOn(\DateTimeImmutable $lastDay, array $steps, int $designs, ?int $restDay): array
    {
        $halfDays = new BackwardHalfDays(BusinessTime::midnightOf($lastDay), $restDay);
        $schedule = [];
        foreach (array_reverse($steps) as $step) {
            $halves = StepDuration::halves($step['days']) * ($step['perDesign'] ? max(1, $designs) : 1);
            [$start, $end] = $halfDays->take($halves, !$step['waiting']);
            array_unshift($schedule, new ScheduledStep($step['label'], $step['days'], $step['perDesign'], $step['waiting'], $halves / 2, $step['done'], $start, $end));
        }

        return $schedule;
    }
}
