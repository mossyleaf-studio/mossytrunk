<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Shared\Domain\ContributionRates;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ContributionRatesPayload
{
    /**
     * @param list<ContributionYearPayload> $years
     */
    public function __construct(
        #[Assert\Count(min: 1, minMessage: 'contributionRates.years.required')]
        #[BoundedList(Limit::LIST_ENTRIES)]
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
