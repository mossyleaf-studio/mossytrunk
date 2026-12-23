<?php

declare(strict_types=1);

namespace App\Reporting\Application\Dashboard\GetDashboard;

use App\Reporting\Application\CatalogueAlertCounts;
use App\Shared\Domain\ContributionRates;

final readonly class DashboardView
{
    /**
     * @param list<int>                                                                               $years
     * @param list<array<string, int>>                                                                $months
     * @param array<string, int>                                                                      $total
     * @param list<array<string, int>>                                                                $byYear
     * @param list<array{id: string, name: string, startDate: string, turnover: int, result: int}>    $events
     * @param list<array{id: string, name: string, categoryName: ?string, quantity: int, sales: int}> $products
     * @param list<array{name: ?string, quantity: int, sales: int}>                                   $categories
     */
    public function __construct(
        public int $year,
        public array $years,
        public array $months,
        public array $total,
        public array $byYear,
        public array $events,
        public array $products,
        public array $categories,
        public CatalogueAlertCounts $alerts,
        public ContributionRates $rates,
    ) {
    }
}
