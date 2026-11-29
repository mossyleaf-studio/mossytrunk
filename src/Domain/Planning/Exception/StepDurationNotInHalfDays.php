<?php

declare(strict_types=1);

namespace App\Domain\Planning\Exception;

final class StepDurationNotInHalfDays extends InvalidRelease
{
    public function __construct(string $step)
    {
        parent::__construct('planning.step_duration_not_in_half_days', ['step' => $step]);
    }
}
