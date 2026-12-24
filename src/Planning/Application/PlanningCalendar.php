<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Planning\Domain\CommissionPlanRepository;
use App\Planning\Domain\CommissionSchedule;
use App\Planning\Domain\PlanningSettings;
use App\Planning\Domain\PlanningSettingsRepository;
use Psr\Clock\ClockInterface;

final readonly class PlanningCalendar
{
    public function __construct(
        private PlanningSettingsRepository $settings,
        private CommissionPlanRepository $plans,
        private ClockInterface $clock,
    ) {
    }

    public function today(): PlanningDay
    {
        $settings = $this->settings->current();

        $restDay = null === $settings ? PlanningSettings::DEFAULT_REST_DAY : $settings->restDay();

        $commissions = CommissionSchedule::of($this->plans->all(), $restDay);

        return new PlanningDay(
            $this->clock->now(),
            $settings?->readyDaysBefore() ?? PlanningSettings::DEFAULT_READY_DAYS_BEFORE,
            $restDay,
            $commissions,
            $commissions->taken(),
        );
    }
}
