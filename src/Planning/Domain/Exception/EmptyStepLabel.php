<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class EmptyStepLabel extends InvalidRelease
{
    public function __construct()
    {
        parent::__construct('planning.empty_step_label');
    }
}
