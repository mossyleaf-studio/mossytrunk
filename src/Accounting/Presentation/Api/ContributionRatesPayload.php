<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Shared\Domain\ContributionRates;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ContributionRatesPayload
{
    /**
     * @param list<ContributionYearPayload> $years
     */
    public function __construct(
        #[Assert\Valid]
        #[Assert\Count(min: 1, minMessage: 'contributionRates.years.required')]
        public array $years = [],
    ) {
    }

    /**
     * @return array<int, ContributionRates>
     */
    public function byYear(): array
    {
        $byYear = [];
        foreach ($this->years as $year) {
            $byYear[$year->year] = $year->rates();
        }

        return $byYear;
    }
}
