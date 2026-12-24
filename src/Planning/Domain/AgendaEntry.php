<?php

declare(strict_types=1);

namespace App\Planning\Domain;

interface AgendaEntry
{
    public function start(): \DateTimeImmutable;

    public function end(): \DateTimeImmutable;
}
