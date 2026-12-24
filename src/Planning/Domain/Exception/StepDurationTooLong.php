<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class StepDurationTooLong extends InvalidRelease
{
    public function __construct(string $step, int $max)
    {
        parent::__construct('planning.step_duration_too_long', ['step' => $step, 'max' => $max]);
    }
}
