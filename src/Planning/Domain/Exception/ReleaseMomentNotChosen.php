<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class ReleaseMomentNotChosen extends InvalidRelease
{
    public function __construct(string $name)
    {
        parent::__construct('planning.release_moment_not_chosen', ['name' => $name]);
    }
}
