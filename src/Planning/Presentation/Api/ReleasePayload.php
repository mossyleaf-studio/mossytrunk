<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Domain\PlannedStep;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReleasePayload
{
    /**
     * @param list<StepPayload> $steps
     */
    public function __construct(
        public ?\DateTimeImmutable $day = null,
        #[Assert\Ulid(message: 'event.invalid')]
        public ?string $eventId = null,
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $steps = [],
    ) {
    }

    /**
     * @return list<PlannedStep>
     */
    public function steps(): array
    {
        return StepPayload::toSteps($this->steps);
    }
}
