<?php

declare(strict_types=1);

namespace App\Planning\Domain;

final readonly class TakenDays
{
    /**
     * @param array<string, int> $halves half days taken, by day (Y-m-d)
     */
    public function __construct(private array $halves = [])
    {
    }

    public function any(): bool
    {
        return [] !== $this->halves;
    }

    public function firstDifference(self $other): ?string
    {
        $differing = array_keys(array_diff_assoc($this->halves, $other->halves) + array_diff_assoc($other->halves, $this->halves));

        return [] === $differing ? null : min($differing);
    }

    public function of(\DateTimeImmutable $day): int
    {
        return $this->halves[$day->format('Y-m-d')] ?? 0;
    }
}
