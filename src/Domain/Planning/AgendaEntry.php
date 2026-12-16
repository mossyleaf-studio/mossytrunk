<?php

declare(strict_types=1);

namespace App\Domain\Planning;

interface AgendaEntry
{
    public function state(): StepState;

    public function start(): \DateTimeImmutable;

    public function end(): \DateTimeImmutable;
}
