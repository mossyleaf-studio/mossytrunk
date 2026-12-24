<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Planning\Domain\Exception\EstimateNotInHalfDays;
use App\Planning\Domain\Exception\EstimateOutOfRange;
use App\Planning\Domain\Exception\MarginOutOfRange;

final class CommissionEffort
{
    public const int DEFAULT_MARGIN = 40;
    public const int MAX_DAYS = 365;
    public const int MAX_MARGIN = 500;

    public static function halves(int|float $days): int
    {
        if ($days < 0.5 || $days > self::MAX_DAYS) {
            throw new EstimateOutOfRange(self::MAX_DAYS);
        }
        if (floor($days * 2) !== $days * 2.0) {
            throw new EstimateNotInHalfDays();
        }

        return StepDuration::halves($days);
    }

    public static function margin(int $percent): int
    {
        return $percent >= 0 && $percent <= self::MAX_MARGIN ? $percent : throw new MarginOutOfRange(self::MAX_MARGIN);
    }

    public static function plannedHalves(int $estimateHalves, int $marginPercent): int
    {
        $halvesTimesHundred = $estimateHalves * (100 + $marginPercent);
        $wholeDayHalves = 2 * (($halvesTimesHundred - $halvesTimesHundred % 200) / 200);

        return max($estimateHalves, (int) $wholeDayHalves);
    }
}
