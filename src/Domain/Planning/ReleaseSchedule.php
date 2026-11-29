<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use App\Domain\Shared\BusinessTime;

final class ReleaseSchedule
{
    /**
     * @param list<array{label: string, days: int|float, perDesign: bool, done: bool}> $steps
     *
     * @return list<ScheduledStep>
     */
    public static function endingOn(\DateTimeImmutable $lastDay, array $steps, int $designs): array
    {
        $last = BusinessTime::midnightOf($lastDay);
        $halvesAfter = 0;
        $schedule = [];
        foreach (array_reverse($steps) as $step) {
            $halves = StepDuration::halves($step['days']) * ($step['perDesign'] ? max(1, $designs) : 1);
            $start = self::dayOf($last, $halvesAfter + $halves - 1);
            array_unshift($schedule, new ScheduledStep($step['label'], $step['days'], $step['perDesign'], $halves / 2, $step['done'], $start, self::dayOf($last, $halvesAfter)));
            $halvesAfter += $halves;
        }

        return $schedule;
    }

    private static function dayOf(\DateTimeImmutable $last, int $halvesAfter): \DateTimeImmutable
    {
        return $last->modify(\sprintf('-%d days', intdiv($halvesAfter, 2)));
    }
}
