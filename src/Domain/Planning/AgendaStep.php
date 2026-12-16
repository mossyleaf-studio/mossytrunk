<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use Symfony\Component\Uid\Ulid;

final readonly class AgendaStep implements AgendaEntry
{
    public function __construct(
        public Ulid $releaseId,
        public ScheduledStep $step,
        private StepState $state,
    ) {
    }

    public static function on(Ulid $releaseId, ScheduledStep $step, \DateTimeImmutable $today): self
    {
        return new self($releaseId, $step, $step->stateOn($today));
    }

    public function state(): StepState
    {
        return $this->state;
    }

    public function start(): \DateTimeImmutable
    {
        return $this->step->start;
    }

    public function end(): \DateTimeImmutable
    {
        return $this->step->end;
    }
}
