<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Domain\PlannedStep;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class StepPayload
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public string $label = '',
        public float $days = 1,
        public bool $perDesign = false,
        public bool $waiting = false,
        public bool $done = false,
    ) {
    }

    /**
     * @param list<self> $steps
     *
     * @return list<PlannedStep>
     */
    public static function toSteps(array $steps): array
    {
        return array_map(static fn (self $step) => new PlannedStep($step->label, $step->days, $step->perDesign, $step->waiting, $step->done), $steps);
    }
}
