<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

interface SyncLock
{
    public function acquire(): bool;

    public function release(): void;
}
