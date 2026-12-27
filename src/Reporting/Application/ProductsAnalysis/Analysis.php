<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsAnalysis;

use App\Reporting\Domain\Analysis\CategoryBenchmark;
use App\Reporting\Domain\Analysis\MarginClass;
use App\Reporting\Domain\Analysis\OrderCalendar;
use App\Reporting\Domain\Analysis\UnitsByEvent;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;

final readonly class Analysis
{
    /**
     * @param array<string, AnalysedProduct>                              $analysed
     * @param array<string, CategoryBenchmark>                            $benchmarks
     * @param array<string, array{class: MarginClass, cumulative: Money}> $ranking
     * @param array{cost: int, stockCost: int}|null                       $sleepingStock
     */
    public function __construct(
        public DateRange $range,
        public bool $current,
        public OrderCalendar $calendar,
        public UnitsByEvent $units,
        public array $analysed,
        public array $benchmarks,
        public array $ranking,
        public ?array $sleepingStock,
    ) {
    }
}
