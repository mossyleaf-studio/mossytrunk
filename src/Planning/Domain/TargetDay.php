<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Planning\Domain\Exception\DayAndEvent;
use App\Planning\Domain\Exception\DayOrEventMissing;
use App\Shared\Domain\BusinessTime;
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
