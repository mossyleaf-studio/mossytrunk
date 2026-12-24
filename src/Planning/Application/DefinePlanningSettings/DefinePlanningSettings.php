<?php

declare(strict_types=1);

namespace App\Planning\Application\DefinePlanningSettings;

use App\Planning\Domain\CommissionEffort;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\PlanningSettings;

final readonly class DefinePlanningSettings
{
    /**
     * @param list<PlannedStep> $steps
     */
    public function __construct(
        public array $steps,
        public int $readyDaysBefore,
        public ?int $restDay = PlanningSettings::DEFAULT_REST_DAY,
        public int $commissionMargin = CommissionEffort::DEFAULT_MARGIN,
    ) {
    }
}
