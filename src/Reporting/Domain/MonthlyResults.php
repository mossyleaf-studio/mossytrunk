<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Money;
use App\Shared\Domain\YearlyContributionRates;

final readonly class MonthlyResults
{
    /**
     * @param array<string, PeriodResult> $months
     */
    private function __construct(private array $months)
    {
    }

    /**
     * @param array<string, SalesTotals>      $salesByMonth
     * @param list<EventAmounts>              $events
     * @param array<string, CommissionTotals> $commissionsByMonth
     */
    public static function of(array $salesByMonth, array $events, array $commissionsByMonth, YearlyContributionRates $contributionRates): self
    {
        $expensesByMonth = [];
        $consumedByMonth = [];
        $donationsByMonth = [];
        foreach ($events as $event) {
            $month = BusinessTime::month($event->start);
            $expensesByMonth[$month] = ($expensesByMonth[$month] ?? Money::zero())->add($event->expenses);
            $consumedByMonth[$month] = ($consumedByMonth[$month] ?? Money::zero())->add($event->consumedSupplies);
            $donationsByMonth[$month] = ($donationsByMonth[$month] ?? Money::zero())->add($event->donations);
        }

        $months = [];
        foreach (array_unique([...array_keys($salesByMonth), ...array_keys($expensesByMonth), ...array_keys($commissionsByMonth)]) as $month) {
            $rates = $contributionRates->of((int) explode('-', $month)[0]);
            $sales = SalesFigures::of($salesByMonth[$month] ?? SalesTotals::zero(), $expensesByMonth[$month] ?? Money::zero(), $rates, $consumedByMonth[$month] ?? Money::zero(), $donationsByMonth[$month] ?? Money::zero());
            $months[$month] = PeriodResult::of($sales, $commissionsByMonth[$month] ?? CommissionTotals::zero(), $rates);
        }

        return new self($months);
    }

    public function month(int $year, int $month): PeriodResult
    {
        return $this->months[\sprintf('%04d-%02d', $year, $month)] ?? PeriodResult::zero();
    }

    public function year(int $year): PeriodResult
    {
        $total = PeriodResult::zero();
        for ($month = 1; $month <= 12; ++$month) {
            $total = $total->add($this->month($year, $month));
        }

        return $total;
    }

    /**
     * @return list<int>
     */
    public function years(int ...$included): array
    {
        return SalesYears::of(array_keys($this->months), ...$included);
    }
}
