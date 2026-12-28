<?php

declare(strict_types=1);

namespace App\Event\Domain;

use Symfony\Component\Uid\Ulid;

interface EventActivity
{
    public function exists(Ulid $eventId): bool;
}
