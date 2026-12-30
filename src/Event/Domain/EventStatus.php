<?php

declare(strict_types=1);

namespace App\Event\Domain;

enum EventStatus: string
{
    case ToApply = 'to_apply';
    case Applied = 'applied';
    case Confirmed = 'confirmed';
    case Refused = 'refused';
    case Dropped = 'dropped';

    public function isCalledOff(): bool
    {
        return self::Refused === $this || self::Dropped === $this;
    }

    public function sentOnAfter(self $from, ?\DateTimeImmutable $kept, ?\DateTimeImmutable $today): ?\DateTimeImmutable
    {
        return match ($this) {
            self::ToApply => null,
            self::Applied => $kept ?? (self::Applied === $from ? null : $today),
            default => $kept,
        };
    }
}
