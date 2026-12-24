<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Domain\CommissionEffort;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\PlanningSettings;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PlanningSettingsPayload
{
    /**
     * @param list<StepPayload> $steps
     */
    public function __construct(
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $steps = [],
        #[Assert\LessThanOrEqual(Limit::DAYS, message: 'count.tooLarge')]
        public int $readyDaysBefore = PlanningSettings::DEFAULT_READY_DAYS_BEFORE,
        public ?int $restDay = PlanningSettings::DEFAULT_REST_DAY,
        public int $commissionMargin = CommissionEffort::DEFAULT_MARGIN,
    ) {
    }

    /**
     * @return list<PlannedStep>
     */
    public function toSteps(): array
    {
        return StepPayload::toSteps($this->steps);
    }
}
