<?php

declare(strict_types=1);

namespace App\Planning\Application\GetPlanningSettings;

final readonly class PlanningSettingsView
{
    /**
     * @param list<array{label: string, days: int|float, perDesign: bool, waiting: bool}> $steps
     */
    public function __construct(
        public array $steps,
        public int $readyDaysBefore,
        public ?int $restDay,
        public int $commissionMargin,
    ) {
    }
}
