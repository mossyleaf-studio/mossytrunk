<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork;

use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\Release;

final readonly class ReleaseChange
{
    /**
     * @param list<PlannedStep>                             $steps
     * @param \DateTimeImmutable|null                       $day   the new release day, when it moves
     * @param array{kind: string, id: string, name: string} $owner
     */
    public function __construct(
        public Release $release,
        public array $steps,
        public ?\DateTimeImmutable $day,
        public array $owner,
    ) {
    }

    public function applyTo(Release $release): void
    {
        if (null !== $this->day) {
            $release->schedule($this->day, null);
        }
        $release->hold($this->steps);
    }
}
