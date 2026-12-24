<?php

declare(strict_types=1);

namespace App\Planning\Domain;

final class BackwardHalfDays
{
    private int $taken = 0;

    public function __construct(
        private readonly \DateTimeImmutable $lastDay,
        private readonly ?int $restDay,
        private readonly TakenDays $takenDays,
    ) {
    }

    /**
     * @return array{\DateTimeImmutable, \DateTimeImmutable}
     */
    public function take(int $count, bool $work): array
    {
        $days = [];
        while (\count($days) < $count) {
            $half = $this->taken % 2;
            $day = $this->lastDay->modify(\sprintf('-%d days', intdiv($this->taken++, 2)));
            if (!$work || (!$this->isRestDay($day) && $half >= $this->takenDays->of($day))) {
                $days[] = $day;
            }
        }

        return [$days[\count($days) - 1], $days[0]];
    }

    public function restartBefore(\DateTimeImmutable $day): void
    {
        $this->taken = 2 * ((int) $day->diff($this->lastDay)->format('%r%a') + 1);
    }

    public function endBy(\DateTimeImmutable $day): void
    {
        $this->taken = max($this->taken, 2 * (int) $day->diff($this->lastDay)->format('%r%a'));
    }

    private function isRestDay(\DateTimeImmutable $day): bool
    {
        return (int) $day->format('N') === $this->restDay;
    }
}
