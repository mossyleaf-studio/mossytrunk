<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use App\Domain\Planning\Exception\DayAndEvent;
use App\Domain\Planning\Exception\DayOrEventMissing;
use App\Domain\Shared\BusinessTime;
use Symfony\Component\Uid\Ulid;

final class TargetDay
{
    public static function chosen(?\DateTimeImmutable $day, ?Ulid $eventId): ?\DateTimeImmutable
    {
        if (null === $day && null === $eventId) {
            throw new DayOrEventMissing();
        }
        if (null !== $day && null !== $eventId) {
            throw new DayAndEvent();
        }

        return null === $day ? null : BusinessTime::midnightOf($day);
    }

    public static function of(?\DateTimeImmutable $day, ?EventDays $days): \DateTimeImmutable
    {
        return BusinessTime::midnightOf($day ?? $days->start ?? throw new DayOrEventMissing());
    }
}
