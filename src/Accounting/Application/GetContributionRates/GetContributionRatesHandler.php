<?php

declare(strict_types=1);

namespace App\Accounting\Application\GetContributionRates;

use App\Accounting\Application\CommissionReceipt;
use App\Accounting\Application\CommissionReceipts;
use App\Reporting\Application\SalesLedger;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\DateRange;
use Psr\Clock\ClockInterface;

final readonly class GetContributionRatesHandler
{
    public const int EARLIEST_YEAR = 2000;

    public function __construct(
        private WorkspaceContext $workspace,
        private SalesLedger $sales,
        private CommissionReceipts $commissions,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<array{year: int, sales: int, commissions: int}>
     */
    public function __invoke(): array
    {
        $rates = $this->workspace->current()->contributionRates();
        $now = $this->clock->now();
        $current = DateRange::yearOf($now);
        $years = [
            $current,
            DateRange::yearOf($this->sales->firstSaleAt() ?? $now),
            ...array_map(static fn (CommissionReceipt $receipt): int => $receipt->firstYear(), $this->commissions->ofWorkspace()),
            ...$rates->years(),
        ];

        return array_map(static fn (int $year): array => ['year' => $year, 'sales' => $rates->of($year)->sales, 'commissions' => $rates->of($year)->commissions], range($current, max(self::EARLIEST_YEAR, min($years))));
    }
}
