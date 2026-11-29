<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use App\Domain\Planning\Exception\DuplicateStepLabel;
use App\Domain\Planning\Exception\EmptyStepLabel;

final class StepList
{
    /**
     * @param list<array{label: string, days: int|float, perDesign?: bool, waiting?: bool, done?: bool}> $steps
     *
     * @return list<array{label: string, days: int|float, perDesign: bool, waiting: bool, done: bool}>
     */
    public static function clean(array $steps): array
    {
        $clean = [];
        foreach ($steps as $step) {
            $label = trim($step['label']);
            if ('' === $label) {
                throw new EmptyStepLabel();
            }
            if (\in_array($label, array_column($clean, 'label'), true)) {
                throw new DuplicateStepLabel($label);
            }
            $clean[] = ['label' => $label, 'days' => StepDuration::days($label, $step['days']), 'perDesign' => $step['perDesign'] ?? false, 'waiting' => $step['waiting'] ?? false, 'done' => $step['done'] ?? false];
        }

        return $clean;
    }
}
