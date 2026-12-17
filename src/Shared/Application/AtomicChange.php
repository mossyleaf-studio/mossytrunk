<?php

declare(strict_types=1);

namespace App\Shared\Application;

use Symfony\Component\Uid\Ulid;

interface AtomicChange
{
    /**
     * @template T
     *
     * @param callable(): T $change
     *
     * @return T
     */
    public function apply(callable $change, ?Ulid $workspace = null): mixed;
}
