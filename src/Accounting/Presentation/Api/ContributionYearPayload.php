<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Accounting\Application\GetContributionRates\GetContributionRatesHandler;
use App\Shared\Domain\ContributionRates;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ContributionYearPayload
{
    public function __construct(
        #[Assert\Range(notInRangeMessage: 'contributionRates.year.invalid', min: GetContributionRatesHandler::EARLIEST_YEAR, max: 2100)]
        public int $year = 0,
        #[Assert\NotNull(message: 'contributionRates.rate.required')]
        public ?int $sales = null,
        #[Assert\NotNull(message: 'contributionRates.rate.required')]
        public ?int $commissions = null,
    ) {
    }

    public function rates(): ContributionRates
    {
        return ContributionRates::of($this->sales ?? 0, $this->commissions ?? 0);
    }
}
