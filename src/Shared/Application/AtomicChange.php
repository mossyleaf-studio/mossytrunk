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
     * @param Ulid|null     $workspace the workspace to hold when nobody is signed in yet, else the signed-in user's
     *
     * @return T
     */
    public function apply(callable $change, ?Ulid $workspace = null): mixed;
}
