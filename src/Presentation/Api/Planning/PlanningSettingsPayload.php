<?php

declare(strict_types=1);

namespace App\Presentation\Api\Planning;

use App\Domain\Planning\PlanningSettings;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PlanningSettingsPayload
{
    /**
     * @param list<StepPayload> $steps
     */
    public function __construct(
        #[Assert\Valid]
        public array $steps = [],
        public int $readyDaysBefore = PlanningSettings::DEFAULT_READY_DAYS_BEFORE,
        public ?int $restDay = PlanningSettings::DEFAULT_REST_DAY,
    ) {
    }

    /**
     * @return list<array{label: string, days: float, perDesign: bool, waiting: bool}>
     */
    public function toSteps(): array
    {
        return array_map(static fn (array $step) => ['label' => $step['label'], 'days' => $step['days'], 'perDesign' => $step['perDesign'], 'waiting' => $step['waiting']], StepPayload::toSteps($this->steps));
    }
}
