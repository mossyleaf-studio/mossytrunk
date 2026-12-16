<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use Symfony\Component\Uid\Ulid;

final readonly class AgendaRestock implements AgendaEntry
{
    public function __construct(
        public Ulid $restockId,
        private StepState $state,
        private \DateTimeImmutable $orderBy,
    ) {
    }

    public function state(): StepState
    {
        return $this->state;
    }

    public function start(): \DateTimeImmutable
    {
        return $this->orderBy;
    }

    public function end(): \DateTimeImmutable
    {
        return $this->orderBy;
    }
}
