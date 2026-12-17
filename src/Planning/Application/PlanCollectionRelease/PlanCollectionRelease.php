<?php

declare(strict_types=1);

namespace App\Planning\Application\PlanCollectionRelease;

use App\Planning\Domain\PlannedStep;

final readonly class PlanCollectionRelease
{
    /**
     * @param list<PlannedStep> $steps
     */
    public function __construct(
        public string $collectionId,
        public ?\DateTimeImmutable $day,
        public ?string $eventId,
        public array $steps,
    ) {
    }
}
