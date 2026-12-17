<?php

declare(strict_types=1);

namespace App\Planning\Application\PlanDesignRelease;

use App\Planning\Domain\PlannedStep;

final readonly class PlanDesignRelease
{
    /**
     * @param list<PlannedStep> $steps
     */
    public function __construct(
        public string $designId,
        public ?\DateTimeImmutable $day,
        public ?string $eventId,
        public array $steps,
    ) {
    }
}
