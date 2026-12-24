<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsAnalysis;

use App\Reporting\Domain\Analysis\CategoryBenchmark;
use App\Reporting\Domain\Analysis\Exposure;
use App\Reporting\Domain\Analysis\MarginClass;
use App\Reporting\Domain\Analysis\SoldEvent;
use App\Reporting\Domain\Analysis\Verdict;
use App\Reporting\Domain\StockPotential;
use App\Shared\Domain\Money;

final readonly class ProductsAnalysisView
{
    /**
     * @param array{enoughOrders: int, popularPercent: int, profitablePercent: int, classAPercent: int, classBPercent: int}                                                                                                                                                                                                                                                                                                                                                                                                                                                            $rules
     * @param array{choice: string, from: string, to: string, current: bool}                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           $period
     * @param list<array{id: string, name: string, from: string, to: string, orders: int}>                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             $events
     * @param array{id: string, name: string, from: string, to: string, orders: int}|null                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              $busiestEvent
     * @param list<array{id: string, name: string, judged: int, averagePace: float|null, popularFrom: float|null, averageUnitMargin: int|null, unitMarginFrom: int|null}>                                                                                                                                                                                                                                                                                                                                                                                                              $categories
     * @param list<array{id: string, name: string, categoryId: string, categoryName: string, units: int, fullPriceUnits: int, discountedUnits: int, gross: int, discountedGross: int, discount: int, revenue: int, cost: int, margin: int, unknownCost: bool, unitMargin: int|null, availableSince: string, exposure: int, ordersSinceArrival: int, per100Orders: float|null, class: string, quadrant: string|null, cumulativeMargin: int, onHand: int, coverOrders: int|null, stock: string|null, byEvent: list<int|null>, offEvent: int, reason: string|null, verdict: string|null}> $products
     * @param array{units: int, discountedUnits: int, revenue: int, margin: int, onHand: int, sleepingStock: array{cost: int, stockCost: int}|null}                                                                                                                                                                                                                                                                                                                                                                                                                                    $totals
     */
    public function __construct(
        public array $rules,
        public array $period,
        public int $orders,
        public int $offEventOrders,
        public array $events,
        public ?array $busiestEvent,
        public array $categories,
        public array $products,
        public array $totals,
    ) {
    }

    public static function of(string $choice, Analysis $analysis): self
    {
        $rows = [];
        foreach ($analysis->ranking as $key => $rank) {
            $rows[] = ProductRow::of($analysis->analysed[$key], $rank, $analysis->benchmarks[$analysis->analysed[$key]->categoryKey()], $analysis);
        }
        $calendar = $analysis->calendar;
        $busiest = $calendar->busiestEvent();

        return new self(
            [
                'enoughOrders' => Exposure::ENOUGH_ORDERS,
                'popularPercent' => CategoryBenchmark::POPULAR_PERCENT,
                'profitablePercent' => CategoryBenchmark::PROFITABLE_PERCENT,
                'classAPercent' => MarginClass::A_UNDER_PERCENT,
                'classBPercent' => MarginClass::B_UNDER_PERCENT,
            ],
            ['choice' => $choice, 'from' => $analysis->range->start()->format('Y-m-d'), 'to' => $analysis->range->end()->format('Y-m-d'), 'current' => $analysis->current],
            $calendar->orders(),
            $calendar->offEventOrders(),
            array_map(static fn (SoldEvent $event): array => self::event($event, $analysis), $calendar->events()),
            null === $busiest ? null : self::event($busiest, $analysis),
            self::categories($analysis),
            $rows,
            [
                'units' => array_sum(array_column($rows, 'units')),
                'discountedUnits' => array_sum(array_column($rows, 'discountedUnits')),
                'revenue' => array_sum(array_column($rows, 'revenue')),
                'margin' => array_sum(array_column($rows, 'margin')),
                'onHand' => array_sum(array_column($rows, 'onHand')),
                'sleepingStock' => self::sleepingStock($analysis, $rows),
            ],
        );
    }

    /**
     * @param list<array{id: string, verdict: string|null}> $rows
     *
     * @return array{cost: int, stockCost: int}|null
     */
    private static function sleepingStock(Analysis $analysis, array $rows): ?array
    {
        if (null === $analysis->stockCost) {
            return null;
        }
        $cost = Money::zero();
        foreach ($rows as $row) {
            if (Verdict::Discontinue->value === $row['verdict']) {
                $cost = $cost->add(StockPotential::of($analysis->analysed[$row['id']]->product)->stockCost);
            }
        }

        return ['cost' => $cost->amount(), 'stockCost' => $analysis->stockCost->amount()];
    }

    /**
     * @return array{id: string, name: string, from: string, to: string, orders: int}
     */
    private static function event(SoldEvent $event, Analysis $analysis): array
    {
        return ['id' => (string) $event->id, 'name' => $event->name, 'from' => $event->from, 'to' => $event->to, 'orders' => $analysis->calendar->ordersAt($event)];
    }

    /**
     * @return list<array{id: string, name: string, judged: int, averagePace: float|null, popularFrom: float|null, averageUnitMargin: int|null, unitMarginFrom: int|null}>
     */
    private static function categories(Analysis $analysis): array
    {
        $categories = [];
        foreach ($analysis->analysed as $product) {
            $benchmark = $analysis->benchmarks[$product->categoryKey()];
            $categories[$product->categoryKey()] = ['id' => $product->categoryKey(), 'name' => $product->product->categoryName, 'judged' => $benchmark->judged, 'averagePace' => $benchmark->averagePace(), 'popularFrom' => $benchmark->popularFrom(), 'averageUnitMargin' => $benchmark->averageUnitMargin()?->amount(), 'unitMarginFrom' => $benchmark->unitMarginFrom()?->amount()];
        }

        return array_values($categories);
    }
}
