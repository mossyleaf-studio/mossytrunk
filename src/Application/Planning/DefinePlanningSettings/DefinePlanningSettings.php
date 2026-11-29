<?php

declare(strict_types=1);

namespace App\Application\Planning\DefinePlanningSettings;

use App\Domain\Planning\PlanningSettings;

final readonly class DefinePlanningSettings
{
    /**
     * @param list<array{label: string, days: int|float, perDesign?: bool, waiting?: bool}> $steps
     */
    public function __construct(
        public array $steps,
        public int $readyDaysBefore,
        public ?int $restDay = PlanningSettings::DEFAULT_REST_DAY,
    ) {
    }
}
