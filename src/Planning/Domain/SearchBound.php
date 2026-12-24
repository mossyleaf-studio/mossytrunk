<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Planning\Domain\Exception\SearchOutOfBounds;

final class SearchBound
{
    public const int DAYS = 36_525;
    public const int HALF_DAYS = 2 * self::DAYS;
    public const int RELEASE_DAYS = 3_660;

    public static function check(int $step, int $bound): void
    {
        if ($step > $bound) {
            throw new SearchOutOfBounds();
        }
    }
}
