<?php

declare(strict_types=1);

namespace App\Reporting\Application\Dashboard\GetDashboard;

use App\Event\Application\EventResults;
use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Reporting\Application\CatalogueAlerts;
use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Application\ProductTypeNames;
use App\Reporting\Application\SalesLedger;
use App\Reporting\Domain\EventAmounts;
use App\Reporting\Domain\MonthlyResults;
use App\Reporting\Domain\ProductSales;
use App\Reporting\Domain\SalesByProduct;
use App\Reporting\Domain\SalesFigures;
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
        $figures = $this->eventResults->byEvent();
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
            $this->eventsOf($year, $events, $figures),
            array_map(static fn (ProductSales $product): array => [
                'id' => (string) $product->productId,
                'name' => $product->productName,
                'typeName' => $typeNames[(string) $product->productId] ?? null,
                'quantity' => $product->quantity,
                'sales' => $product->sales->amount(),
            ], \array_slice($sales, 0, self::TOP_PRODUCTS)),
            $this->salesByType($sales, $typeNames),
            $alerts->withoutCost,
            $alerts->lowStock,
            $alerts->negativeStock,
        );
    }

    /**
     * @param list<Event>                 $events
     * @param array<string, SalesFigures> $figures
     *
     * @return list<array{id: string, name: string, startDate: string, turnover: int, result: int}>
     */
    private function eventsOf(int $year, array $events, array $figures): array
    {
        $rows = [];
        foreach ($events as $event) {
            if (!$event->startsIn($year)) {
                continue;
            }
            $result = $figures[(string) $event->id()];
            $rows[] = [
                'id' => (string) $event->id(),
                'name' => $event->name(),
                'startDate' => $event->period()->start()->format('Y-m-d'),
                'turnover' => $result->turnover->amount(),
                'result' => $result->result->amount(),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $b['result'] <=> $a['result']);

        return $rows;
    }

    /**
     * @param list<ProductSales>    $sales
     * @param array<string, string> $typeNames
     *
     * @return list<array{name: ?string, quantity: int, sales: int}>
     */
    private function salesByType(array $sales, array $typeNames): array
    {
        $types = [];
        foreach ($sales as $product) {
            $name = $typeNames[(string) $product->productId] ?? null;
            $key = $name ?? '';
            $types[$key] ??= ['name' => $name, 'quantity' => 0, 'sales' => 0];
            $types[$key]['quantity'] += $product->quantity;
            $types[$key]['sales'] += $product->sales->amount();
        }
        $types = array_values($types);
        usort($types, static fn (array $a, array $b): int => $b['sales'] <=> $a['sales']);

        return $types;
    }
}
