<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsAnalysis;

use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Application\ReportedProducts;
use App\Reporting\Application\SalesCalendar;
use App\Reporting\Domain\Analysis\Arrival;
use App\Reporting\Domain\Analysis\CategoryBenchmark;
use App\Reporting\Domain\Analysis\Exposure;
use App\Reporting\Domain\Analysis\MarginClass;
use App\Reporting\Domain\Analysis\OrderCalendar;
use App\Reporting\Domain\Analysis\UnitsByEvent;
use App\Reporting\Domain\ProductSales;
use App\Reporting\Domain\ReportedProduct;
use App\Reporting\Domain\StockPotential;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;

final readonly class ProductsAnalysis
{
    public function __construct(
        private ProductSalesLedger $sales,
        private SalesCalendar $calendar,
        private ReportedProducts $products,
        private ClockInterface $clock,
        private SleepingStockOfTheYear $sleeping,
    ) {
    }

    public function of(DateRange $range): Analysis
    {
        $current = !$range->isBefore($this->clock->now());
        $calendar = OrderCalendar::of($this->calendar->days($range));
        $units = UnitsByEvent::of($this->calendar->unitsByEvent($range));
        $articles = $this->products->articles();
        $analysed = $this->analysed($articles, $range, $current, $calendar, $units);
        $ranking = MarginClass::ranking(array_map(static fn (AnalysedProduct $product): array => ['name' => $product->product->name, 'margin' => $product->margin()], $analysed));

        $sleepingStock = $current ? [
            'cost' => $this->sleeping->cost($articles)->amount(),
            'stockCost' => Money::sum(array_map(static fn (ReportedProduct $product): Money => StockPotential::of($product)->stockCost, $articles))->amount(),
        ] : null;

        return new Analysis($range, $current, $calendar, $units, $analysed, self::benchmarks($analysed), $ranking, $sleepingStock);
    }

    /**
     * @param list<ReportedProduct> $articles
     *
     * @return array<string, AnalysedProduct>
     */
    private function analysed(array $articles, DateRange $range, bool $current, OrderCalendar $calendar, UnitsByEvent $units): array
    {
        $sold = $this->soldWithin($range);

        $analysed = [];
        foreach ($articles as $product) {
            $key = (string) $product->id;
            $arrival = Arrival::of($product, $units->firstSale($product->id));
            if (null === $arrival || !$arrival->isBy($range->end()->format('Y-m-d'))) {
                continue;
            }
            $onHand = StockPotential::of($product)->units;
            $soldOutAfter = $current && 0 === $onHand ? $units->lastSale($product->id) ?? self::dayBefore($range) : null;
            $analysed[$key] = new AnalysedProduct($product, Exposure::of($calendar, $arrival->day, $sold[$key]->quantity ?? 0, $soldOutAfter), $sold[$key] ?? null, $onHand);
        }

        return $analysed;
    }

    private static function dayBefore(DateRange $range): string
    {
        return $range->start()->modify('-1 day')->format('Y-m-d');
    }

    /**
     * @return array<string, ProductSales>
     */
    private function soldWithin(DateRange $range): array
    {
        $sold = [];
        foreach ($this->sales->within($range) as $sales) {
            $sold[(string) $sales->productId] = $sales;
        }

        return $sold;
    }

    /**
     * @param array<string, AnalysedProduct> $analysed
     *
     * @return array<string, CategoryBenchmark>
     */
    private static function benchmarks(array $analysed): array
    {
        $benchmarks = [];
        foreach ($analysed as $product) {
            $category = $product->categoryKey();
            $benchmarks[$category] = ($benchmarks[$category] ?? CategoryBenchmark::none())->with($product->exposure, $product->margin());
        }

        return $benchmarks;
    }
}
