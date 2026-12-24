<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Shared\Domain\BusinessTime;
use Symfony\Component\Uid\Ulid;

final readonly class AgendaCommission implements AgendaEntry
{
    private function __construct(
        public Ulid $commissionId,
        private \DateTimeImmutable $start,
        private \DateTimeImmutable $end,
        private StepState $state,
    ) {
    }

    public static function on(CommissionPlan $plan, CommissionSchedule $schedule, \DateTimeImmutable $today): self
    {
        $start = $schedule->startOf($plan);
        $end = $schedule->endOf($plan);
        $day = BusinessTime::day($today);
        $state = match (true) {
            $plan->isDone() => StepState::Done,
            BusinessTime::day($end) < $day => StepState::Late,
            BusinessTime::day($start) <= $day => StepState::Ongoing,
            default => StepState::Upcoming,
        };

        return new self($plan->commissionId(), $start, $end, $state);
    }

    public function state(): StepState
    {
        return $this->state;
    }

    public function start(): \DateTimeImmutable
    {
        return $this->start;
    }

    public function end(): \DateTimeImmutable
    {
        return $this->end;
    }
}
