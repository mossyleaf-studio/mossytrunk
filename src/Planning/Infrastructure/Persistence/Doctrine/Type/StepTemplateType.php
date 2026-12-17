<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine\Type;

use App\Planning\Domain\PlannedStep;

final class StepTemplateType extends ReleaseStepsType
{
    public const string NAME = 'step_template';

    protected function stored(PlannedStep $step): array
    {
        return $step->template();
    }
}
