<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use App\Domain\Planning\Exception\NonPositiveStepDuration;
use App\Domain\Planning\Exception\StepDurationNotInHalfDays;

final class StepDuration
{
    public static function days(string $step, int|float $days): int|float
    {
        if ($days < 0.5) {
            throw new NonPositiveStepDuration($step);
        }
        if (floor($days * 2) !== $days * 2.0) {
            throw new StepDurationNotInHalfDays($step);
        }

        return self::halves($days) / 2;
    }

    public static function halves(int|float $days): int
    {
        return (int) round($days * 2);
    }
}
