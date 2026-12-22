<?php

declare(strict_types=1);

namespace App\Integration\Application;

interface PublicationLock
{
    public function acquire(string $service): bool;

    public function release(string $service): void;
}
