<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Planning\Domain\PlanningSettings;
use App\Planning\Domain\PlanningSettingsRepository;
use Psr\Clock\ClockInterface;

final readonly class PlanningCalendar
{
    public function __construct(
        private PlanningSettingsRepository $settings,
        private ClockInterface $clock,
    ) {
    }

    public function today(): PlanningDay
    {
        $settings = $this->settings->current();

        return new PlanningDay(
            $this->clock->now(),
            $settings?->readyDaysBefore() ?? PlanningSettings::DEFAULT_READY_DAYS_BEFORE,
            null === $settings ? PlanningSettings::DEFAULT_REST_DAY : $settings->restDay(),
        );
    }
}
