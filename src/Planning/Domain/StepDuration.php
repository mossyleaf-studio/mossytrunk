<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Planning\Domain\Exception\NonPositiveStepDuration;
use App\Planning\Domain\Exception\StepDurationNotInHalfDays;
use App\Planning\Domain\Exception\StepDurationTooLong;

final class StepDuration
{
    public const int MAX_DAYS = 365;

    public static function days(string $step, int|float $days): int|float
    {
        if ($days < 0.5) {
            throw new NonPositiveStepDuration($step);
        }
        if (floor($days * 2) !== $days * 2.0) {
            throw new StepDurationNotInHalfDays($step);
        }

        if ($days > self::MAX_DAYS) {
            throw new StepDurationTooLong($step, self::MAX_DAYS);
        }

        return self::halves($days) / 2;
    }

    public static function halves(int|float $days): int
    {
        return (int) round($days * 2);
    }
}
