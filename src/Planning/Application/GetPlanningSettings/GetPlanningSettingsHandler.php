<?php

declare(strict_types=1);

namespace App\Planning\Application\GetPlanningSettings;

use App\Planning\Domain\CommissionEffort;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\PlanningSettings;
use App\Planning\Domain\PlanningSettingsRepository;

final readonly class GetPlanningSettingsHandler
{
    public function __construct(
        private PlanningSettingsRepository $settings,
    ) {
    }

    public function __invoke(): PlanningSettingsView
    {
        $settings = $this->settings->current();

        return new PlanningSettingsView(
            array_map(static fn (PlannedStep $step): array => $step->template(), $settings?->steps() ?? []),
            $settings?->readyDaysBefore() ?? PlanningSettings::DEFAULT_READY_DAYS_BEFORE,
            null === $settings ? PlanningSettings::DEFAULT_REST_DAY : $settings->restDay(),
            $settings?->commissionMargin() ?? CommissionEffort::DEFAULT_MARGIN,
        );
    }
}
