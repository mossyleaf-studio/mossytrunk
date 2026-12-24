<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Planning\Domain\Release;

final readonly class TickedDays
{
    public function __construct(
        private ReleaseViews $views,
        private PlanningCalendar $calendar,
    ) {
    }

    public function keep(Release $release): void
    {
        $day = $this->calendar->today();
        if (!$day->taken->any()) {
            return;
        }
        $dates = [];
        foreach ($this->views->of([$release], $day)[0]->steps as $step) {
            $dates[$step['label']] = [$step['start'], $step['end']];
        }
        $release->hold($release->stepsKeeping($dates));
    }
}
