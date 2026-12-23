<?php

declare(strict_types=1);

namespace App\Shared\Domain;

final readonly class YearlyContributionRates
{
    /**
     * @param array<int, ContributionRates> $byYear
     */
    private function __construct(
        private array $byYear,
    ) {
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function with(int $year, ContributionRates $rates): self
    {
        return new self([$year => $rates] + $this->byYear);
    }

    public function of(int $year): ContributionRates
    {
        $earlier = array_filter($this->years(), static fn (int $known): bool => $known <= $year);

        return [] === $earlier ? ContributionRates::standard() : $this->byYear[max($earlier)];
    }

    /**
     * @return list<int>
     */
    public function years(): array
    {
        return array_keys($this->byYear);
    }
}
