<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Domain\Exception\DomainException;

interface IsolatedChange
{
    /**
     * @param callable(): void $change
     */
    public function attempt(callable $change): ?DomainException;

    public function forgetHeld(): void;
}
