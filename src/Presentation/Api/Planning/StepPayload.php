<?php

declare(strict_types=1);

namespace App\Presentation\Api\Planning;

final readonly class StepPayload
{
    public function __construct(
        public string $label = '',
        public float $days = 1,
        public bool $perDesign = false,
        public bool $done = false,
    ) {
    }

    /**
     * @param list<self> $steps
     *
     * @return list<array{label: string, days: float, perDesign: bool, done: bool}>
     */
    public static function toSteps(array $steps): array
    {
        return array_map(static fn (self $step) => ['label' => $step->label, 'days' => $step->days, 'perDesign' => $step->perDesign, 'done' => $step->done], $steps);
    }
}
