<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Planning\Domain\Exception\DuplicateStepLabel;
use App\Planning\Domain\Exception\EmptyStepLabel;

final class StepList
{
    /**
     * @param list<PlannedStep> $steps
     *
     * @return list<PlannedStep>
     */
    public static function clean(array $steps): array
    {
        $clean = [];
        foreach ($steps as $step) {
            $label = trim($step->label);
            if ('' === $label) {
                throw new EmptyStepLabel();
            }
            if (\in_array($label, array_column($clean, 'label'), true)) {
                throw new DuplicateStepLabel($label);
            }
            $clean[] = new PlannedStep($label, StepDuration::days($label, $step->days), $step->perDesign, $step->waiting, $step->done, $step->pinnedStart, $step->pinnedEnd);
        }

        return $clean;
    }
}
