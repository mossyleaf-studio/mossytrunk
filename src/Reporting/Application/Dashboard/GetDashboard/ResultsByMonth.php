<?php

declare(strict_types=1);

namespace App\Reporting\Application\Dashboard\GetDashboard;

use App\Event\Domain\Event;
use App\Reporting\Application\PaidCommissions;
use App\Reporting\Application\SalesLedger;
use App\Reporting\Domain\EventAmounts;
use App\Reporting\Domain\MonthlyResults;
use App\Reporting\Domain\SalesFigures;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\ContributionRates;

final readonly class ResultsByMonth
{
    public function __construct(
        private SalesLedger $sales,
        private PaidCommissions $commissions,
        private WorkspaceContext $workspace,
    ) {
    }

    /**
     * @param list<Event>                 $events
     * @param array<string, SalesFigures> $figures
     */
    public function of(array $events, array $figures): MonthlyResults
    {
        $amounts = array_map(static function (Event $event) use ($figures): EventAmounts {
            $result = $figures[(string) $event->id()];

            return new EventAmounts($event->period()->start(), $result->expenses, $result->consumedSupplies, $result->donations);
        }, $events);

        return MonthlyResults::of($this->sales->totalsByMonth(), $amounts, $this->commissions->totalsByMonth(), $this->workspace->current()->contributionRates());
    }

    public function rates(int $year): ContributionRates
    {
        return $this->workspace->current()->contributionRates()->of($year);
    }
}
