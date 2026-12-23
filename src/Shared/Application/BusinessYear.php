<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Domain\ContributionRates;
use App\Shared\Domain\DateRange;
use Psr\Clock\ClockInterface;

final readonly class BusinessYear
{
    public function __construct(
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
    ) {
    }

    public function current(): int
    {
        return DateRange::yearOf($this->clock->now());
    }

    public function contributionRates(): ContributionRates
    {
        return $this->workspace->current()->contributionRates()->of($this->current());
    }
}
