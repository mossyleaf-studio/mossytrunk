<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsReport;

use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Application\ReportedProducts;
use App\Reporting\Application\ReportPeriod;
use App\Reporting\Application\SoldFigures;
use App\Reporting\Domain\ProductSales;
use App\Reporting\Domain\ReportedProduct;
use App\Reporting\Domain\ReportedStock;

final readonly class GetProductsReportHandler
{
    public function __construct(
        private ProductSalesLedger $sales,
        private ReportedProducts $products,
        private ReportPeriod $periods,
    ) {
    }

    public function __invoke(string $period): ProductsReportView
    {
        $range = $this->periods->resolve($period);

        $sold = [];
        foreach ($this->sales->within($range) as $product) {
            $sold[(string) $product->productId] = $product;
        }

        $rows = [];
        foreach ($this->products->articles() as $product) {
            $key = (string) $product->id;
            if (!isset($sold[$key])) {
                continue;
            }
            $rows[] = self::row($product, $sold[$key]);
        }
        $totals = $this->sales->articleTotals($range);
        usort($rows, static fn (array $a, array $b): int => [$b['revenue'], $a['name']] <=> [$a['revenue'], $b['name']]);

        return new ProductsReportView(
            ['choice' => $period, 'from' => $range->start()->format('Y-m-d'), 'to' => $range->end()->format('Y-m-d')],
            $this->periods->years(),
            $rows,
            [
                'units' => array_sum(array_column($rows, 'units')),
                'discountedUnits' => array_sum(array_column($rows, 'discountedUnits')),
                'gross' => array_sum(array_column($rows, 'gross')),
                'revenue' => array_sum(array_column($rows, 'revenue')),
                'discount' => array_sum(array_column($rows, 'discount')),
                'margin' => array_sum(array_column($rows, 'margin')),
                'orders' => $totals->orders,
                'unknownCostRevenue' => $totals->unknownCostRevenue->amount(),
            ],
            CategoryBreakdown::of($rows),
            $this->previous($period),
        );
    }

    /**
     * @return array{from: string, to: string, orders: int, gross: int, revenue: int, discount: int, margin: int}|null
     */
    private function previous(string $period): ?array
    {
        $range = $this->periods->previous($period);
        if (null === $range) {
            return null;
        }
        $totals = $this->sales->articleTotals($range);

        return 0 === $totals->orders ? null : [
            'from' => $range->start()->format('Y-m-d'),
            'to' => $range->end()->format('Y-m-d'),
            'orders' => $totals->orders,
            'gross' => $totals->gross->amount(),
            'revenue' => $totals->revenue->amount(),
            'discount' => $totals->discount()->amount(),
            'margin' => $totals->margin()->amount(),
        ];
    }

    /**
     * @return array{id: string, name: string, categoryId: string, categoryName: string, units: int, fullPriceUnits: int, discountedUnits: int, gross: int, discountedGross: int, discount: int, revenue: int, cost: int, margin: int, unknownCost: bool, onHand: int}
     */
    private static function row(ReportedProduct $product, ProductSales $sold): array
    {
        return [
            'id' => (string) $product->id,
            'name' => $product->name,
            'categoryId' => (string) $product->categoryId,
            'categoryName' => $product->categoryName,
            ...SoldFigures::of($sold),
            'onHand' => array_sum(array_map(static fn (ReportedStock $stock): int => $stock->onHand, $product->stock)),
        ];
    }
}
