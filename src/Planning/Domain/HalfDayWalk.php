<?php

declare(strict_types=1);

namespace App\Planning\Domain;

final class HalfDayWalk
{
    private int $taken = 0;

    private function __construct(
        private readonly \DateTimeImmutable $from,
        private readonly int $direction,
        private readonly ?int $restDay,
        private readonly TakenDays $takenDays,
    ) {
    }

    public static function backwardFrom(\DateTimeImmutable $lastDay, ?int $restDay, TakenDays $takenDays): self
    {
        return new self($lastDay, -1, $restDay, $takenDays);
    }

    public static function forwardFrom(\DateTimeImmutable $firstDay, ?int $restDay, TakenDays $takenDays): self
    {
        return new self($firstDay, 1, $restDay, $takenDays);
    }

    /**
     * @return array{\DateTimeImmutable, \DateTimeImmutable}
     */
    public function take(int $count, bool $work): array
    {
        $days = [];
        while (\count($days) < $count) {
            SearchBound::check($this->taken + 1, SearchBound::HALF_DAYS);
            $half = $this->taken % 2;
            $day = $this->from->modify(\sprintf('%+d days', $this->direction * intdiv($this->taken++, 2)));
            if (!$work || (!$this->isRestDay($day) && $half >= $this->takenDays->of($day))) {
                $days[] = $day;
            }
        }
        $first = $days[0];
        $last = $days[\count($days) - 1];

        return -1 === $this->direction ? [$last, $first] : [$first, $last];
    }

    public function restartBefore(\DateTimeImmutable $day): void
    {
        $this->taken = 2 * ((int) $day->diff($this->from)->format('%r%a') + 1);
    }

    public function endBy(\DateTimeImmutable $day): void
    {
        $this->taken = max($this->taken, 2 * (int) $day->diff($this->from)->format('%r%a'));
    }

    private function isRestDay(\DateTimeImmutable $day): bool
    {
        return (int) $day->format('N') === $this->restDay;
    }
}
