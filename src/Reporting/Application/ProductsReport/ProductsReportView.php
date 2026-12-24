<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsReport;

final readonly class ProductsReportView
{
    /**
     * @param array{choice: string, from: string, to: string}                                                                                                                                                                                                               $period
     * @param list<int>                                                                                                                                                                                                                                                     $years
     * @param list<array{id: string, name: string, categoryId: string, categoryName: string, units: int, fullPriceUnits: int, discountedUnits: int, gross: int, discountedGross: int, discount: int, revenue: int, cost: int, margin: int, unknownCost: bool, onHand: int}> $products
     * @param array{units: int, discountedUnits: int, gross: int, revenue: int, discount: int, margin: int, orders: int, unknownCostRevenue: int}                                                                                                                           $totals
     * @param list<array{id: string, name: string, units: int, revenue: int, margin: int}>                                                                                                                                                                                  $categories
     * @param array{from: string, to: string, orders: int, gross: int, revenue: int, discount: int, margin: int}|null                                                                                                                                                       $previous
     */
    public function __construct(
        public array $period,
        public array $years,
        public array $products,
        public array $totals,
        public array $categories,
        public ?array $previous,
    ) {
    }
}
