<?php

declare(strict_types=1);

namespace App\Planning\Application\ReplanRelease;

use App\Planning\Domain\PlannedStep;

final readonly class ReplanRelease
{
    /**
     * @param list<PlannedStep> $steps
     */
    public function __construct(
        public string $releaseId,
        public ?\DateTimeImmutable $day,
        public ?string $eventId,
        public array $steps,
    ) {
    }
}
