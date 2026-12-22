<?php

declare(strict_types=1);

namespace App\Accounting\Application\GetUrssafOverview;

use App\Accounting\Application\PeriodTurnover;
use App\Accounting\Domain\DeclarationPeriod;
use App\Accounting\Domain\DeclarationStatus;
use App\Accounting\Domain\UrssafDeclarationRepository;
use App\Reporting\Application\SalesLedger;
use App\Reporting\Domain\SalesYears;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\UrssafContribution;
use Psr\Clock\ClockInterface;

final readonly class GetUrssafOverviewHandler
{
    public function __construct(
        private SalesLedger $sales,
        private UrssafDeclarationRepository $declarations,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(?int $year = null): UrssafOverview
    {
        $today = $this->clock->now();
        $periodicity = $this->workspace->current()->declarationPeriodicity();
        $year ??= DateRange::yearOf($today);
        $salesByMonth = $this->sales->totalsByMonth();
        $paymentsByMonth = $this->sales->turnoverByMonthAndPayment();
        $declarations = [];
        foreach ($this->declarations->all() as $declaration) {
            $declarations[$declaration->period()] = $declaration;
        }
        $first = $this->sales->firstSaleAt() ?? $today;
        $view = fn (DeclarationPeriod $period): DeclarationPeriodView => DeclarationPeriodView::of(PeriodTurnover::of($period, $salesByMonth, $paymentsByMonth), $declarations[$period->key()] ?? null, $today, $first);

        $periods = array_map($view, DeclarationPeriod::ofYear($year, $periodicity));
        $years = SalesYears::of(array_keys($salesByMonth), DateRange::yearOf($today), $year);

        $pending = [];
        for ($period = DeclarationPeriod::containing($first, $periodicity); $period->isOverOn($today); $period = DeclarationPeriod::containing($period->end()->modify('+1 day'), $periodicity)) {
            $candidate = $view($period);
            if (DeclarationStatus::from($candidate->status)->isPending()) {
                $pending[] = $candidate;
            }
        }

        return new UrssafOverview(
            $year,
            $years,
            $periodicity->value,
            UrssafContribution::GOODS_RATE_BASIS_POINTS / 100,
            $periods,
            $pending,
            array_sum(array_map(static fn (DeclarationPeriodView $period): int => $period->turnover, $periods)),
            array_sum(array_map(static fn (DeclarationPeriodView $period): int => $period->contribution, $periods)),
        );
    }
}
