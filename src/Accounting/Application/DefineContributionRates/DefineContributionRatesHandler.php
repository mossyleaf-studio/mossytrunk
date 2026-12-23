<?php

declare(strict_types=1);

namespace App\Accounting\Application\DefineContributionRates;

use App\Identity\Domain\WorkspaceRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\ContributionRates;

final readonly class DefineContributionRatesHandler
{
    public function __construct(
        private WorkspaceContext $workspace,
        private WorkspaceRepository $workspaces,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param array<int, ContributionRates> $ratesByYear
     */
    public function __invoke(array $ratesByYear): void
    {
        $workspace = $this->workspaces->get($this->workspace->current()->id());
        $rates = $workspace->contributionRates();
        foreach ($ratesByYear as $year => $ratesOfYear) {
            $rates = $rates->with($year, $ratesOfYear);
        }
        $workspace->contributeAt($rates);
        $this->transaction->saveChanges();
    }
}
