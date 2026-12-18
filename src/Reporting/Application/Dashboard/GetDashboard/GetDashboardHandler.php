<?php

declare(strict_types=1);

namespace App\Reporting\Application\Dashboard\GetDashboard;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Reporting\Application\CatalogueAlerts;
use App\Reporting\Application\EventResults;
use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Application\ProductTypeNames;
use App\Reporting\Application\SalesLedger;
use App\Reporting\Domain\EventAmounts;
use App\Reporting\Domain\MonthlyResults;
use App\Reporting\Domain\ProductSales;
use App\Reporting\Domain\SalesByProduct;
use App\Shared\Domain\DateRange;
use Psr\Clock\ClockInterface;

final readonly class GetDashboardHandler
{
    private const int TOP_PRODUCTS = 5;

    public function __construct(
        private SalesLedger $sales,
        private ProductSalesLedger $productSales,
        private EventRepository $events,
        private ProductTypeNames $typeNames,
        private CatalogueAlerts $alerts,
        private EventResults $eventResults,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(?int $year = null): DashboardView
    {
        $events = $this->events->all();
        $figures = $this->eventResults->byEvent($events);
        $results = MonthlyResults::of($this->sales->totalsByMonth(), array_map(static fn (Event $event): EventAmounts => new EventAmounts($event->period()->start(), $figures[(string) $event->id()]->expenses, $figures[(string) $event->id()]->consumedSupplies, $figures[(string) $event->id()]->donations), $events));
        $year ??= DateRange::yearOf($this->clock->now());

        $months = [];
        for ($month = 1; $month <= 12; ++$month) {
            $months[] = ['month' => $month] + $results->month($year, $month)->toArray();
        }

        $sales = SalesByProduct::of($this->productSales->within(DateRange::year($year)))->ranked();
        $typeNames = $this->typeNames->of(ProductSales::productIds($sales));
        $alerts = $this->alerts->counts();

        return new DashboardView(
            $year,
            $results->years($year),
            $months,
            $results->year($year)->toArray(),
            array_map(static fn (int $y): array => ['year' => $y] + $results->year($y)->toArray(), $results->years()),
            EventRanking::of($year, $events, $figures),
            array_map(static fn (ProductSales $product): array => [
                'id' => (string) $product->productId,
                'name' => $product->productName,
                'typeName' => $typeNames[(string) $product->productId] ?? null,
                'quantity' => $product->quantity,
                'sales' => $product->sales->amount(),
            ], \array_slice($sales, 0, self::TOP_PRODUCTS)),
            SalesByType::of($sales, $typeNames),
            $alerts->withoutCost,
            $alerts->lowStock,
            $alerts->negativeStock,
        );
    }
}
