<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsAnalysis;

use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Application\ReportPeriod;
use App\Reporting\Application\SalesCalendar;
use App\Reporting\Domain\Analysis\Arrival;
use App\Reporting\Domain\Analysis\Exposure;
use App\Reporting\Domain\Analysis\OrderCalendar;
use App\Reporting\Domain\Analysis\SleepingStock;
use App\Reporting\Domain\Analysis\UnitsByEvent;
use App\Reporting\Domain\ReportedProduct;
use App\Shared\Domain\Money;

final readonly class SleepingStockOfTheYear
{
    public function __construct(
        private ReportPeriod $periods,
        private ProductSalesLedger $sales,
        private SalesCalendar $calendar,
    ) {
    }

    /**
     * @param list<ReportedProduct> $articles
     */
    public function cost(array $articles): Money
    {
        $year = $this->periods->resolve(ReportPeriod::LAST_TWELVE_MONTHS);
        $calendar = OrderCalendar::of($this->calendar->days($year));
        $units = UnitsByEvent::of($this->calendar->unitsByEvent($year));
        $sold = [];
        foreach ($this->sales->within($year) as $sales) {
            $sold[(string) $sales->productId] = $sales->quantity;
        }

        $cost = Money::zero();
        foreach ($articles as $product) {
            $arrival = Arrival::of($product, $units->firstSale($product->id));
            if (null !== $arrival) {
                $cost = $cost->add(SleepingStock::costOf($product, Exposure::of($calendar, $arrival->day, (int) ($sold[(string) $product->id] ?? null))));
            }
        }

        return $cost;
    }
}
