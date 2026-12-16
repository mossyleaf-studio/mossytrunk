<?php

declare(strict_types=1);

namespace App\Shared\Application;

interface AtomicChange
{
    /**
     * @param callable(): void $change
     */
    public function apply(callable $change): void;
}
