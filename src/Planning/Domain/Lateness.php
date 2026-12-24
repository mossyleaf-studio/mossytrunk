<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Shared\Domain\BusinessTime;

final class Lateness
{
    public const int TOLERATED_DAYS = 3;

    public static function days(\DateTimeImmutable $due, \DateTimeImmutable $today): int
    {
        $utc = new \DateTimeZone('UTC');
        $from = new \DateTimeImmutable(BusinessTime::day($due), $utc);

        return (int) $from->diff(new \DateTimeImmutable(BusinessTime::day($today), $utc))->format('%r%a');
    }

    public static function alarming(int $days): bool
    {
        return $days > self::TOLERATED_DAYS;
    }
}
