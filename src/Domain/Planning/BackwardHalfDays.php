<?php

declare(strict_types=1);

namespace App\Domain\Planning;

final class BackwardHalfDays
{
    private int $taken = 0;

    public function __construct(
        private readonly \DateTimeImmutable $lastDay,
        private readonly ?int $restDay,
    ) {
    }

    /**
     * @return array{\DateTimeImmutable, \DateTimeImmutable}
     */
    public function take(int $count, bool $restOnRestDay): array
    {
        $days = [];
        while (\count($days) < $count) {
            $day = $this->lastDay->modify(\sprintf('-%d days', intdiv($this->taken++, 2)));
            if (!$restOnRestDay || !$this->isRestDay($day)) {
                $days[] = $day;
            }
        }

        return [$days[\count($days) - 1], $days[0]];
    }

    private function isRestDay(\DateTimeImmutable $day): bool
    {
        return (int) $day->format('N') === $this->restDay;
    }
}
