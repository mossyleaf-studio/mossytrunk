<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsAnalysis;

use App\Reporting\Application\SoldFigures;
use App\Reporting\Domain\Analysis\CategoryBenchmark;
use App\Reporting\Domain\Analysis\MarginClass;
use App\Reporting\Domain\Analysis\Reason;
use App\Reporting\Domain\Analysis\StockLevel;
use App\Shared\Domain\Money;

final class ProductRow
{
    /**
     * @param array{class: MarginClass, cumulative: Money} $rank
     *
     * @return array{id: string, name: string, categoryId: string, categoryName: string, units: int, fullPriceUnits: int, discountedUnits: int, gross: int, discountedGross: int, discount: int, revenue: int, cost: int, margin: int, unknownCost: bool, unitMargin: int|null, availableSince: string, exposure: int, ordersSinceArrival: int, per100Orders: float|null, class: string, quadrant: string|null, cumulativeMargin: int, onHand: int, coverOrders: int|null, stock: string|null, byEvent: list<int|null>, offEvent: int, reason: string|null, verdict: string|null}
     */
    public static function of(AnalysedProduct $analysed, array $rank, CategoryBenchmark $benchmark, Analysis $analysis): array
    {
        $product = $analysed->product;
        $exposure = $analysed->exposure;
        $quadrant = $benchmark->quadrant($exposure, $analysed->margin());
        $cover = $analysis->current ? $exposure->coverOrders($analysed->onHand) : null;
        $stock = $analysis->current ? StockLevel::of($analysed->onHand, $cover, $analysis->calendar->busiestEventOrders()) : null;
        $reason = null === $stock ? null : Reason::of($exposure, $rank['class'], $quadrant, $stock);

        return [
            'id' => (string) $product->id,
            'name' => $product->name,
            'categoryId' => $analysed->categoryKey(),
            'categoryName' => $product->categoryName,
            ...SoldFigures::of($analysed->sold),
            'unitMargin' => CategoryBenchmark::unitMargin($analysed->margin(), $exposure->units)?->amount(),
            'availableSince' => $exposure->arrival,
            'exposure' => $exposure->orders,
            'ordersSinceArrival' => $exposure->sinceArrival,
            'per100Orders' => $exposure->per100Orders(),
            'class' => $rank['class']->value,
            'quadrant' => $quadrant?->value,
            'cumulativeMargin' => $rank['cumulative']->amount(),
            'onHand' => $analysed->onHand,
            'coverOrders' => $cover,
            'stock' => $stock?->value,
            'byEvent' => $analysis->units->row($product->id, $analysis->calendar->events(), $exposure),
            'offEvent' => $analysis->units->offEvent($product->id),
            'reason' => $reason?->value,
            'verdict' => $reason?->verdict()->value,
        ];
    }
}
