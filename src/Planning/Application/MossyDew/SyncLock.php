<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

interface SyncLock
{
    /**
     * @param callable(): void $sync
     */
    public function run(callable $sync): void;
}
