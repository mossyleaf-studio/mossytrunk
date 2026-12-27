<?php

declare(strict_types=1);

namespace App\Reporting\Domain\Analysis;

use App\Reporting\Domain\ReportedLot;
use App\Reporting\Domain\ReportedProduct;
use App\Reporting\Domain\StockPotential;
use App\Shared\Domain\Money;

final readonly class SleepingStock
{
    public static function costOf(ReportedProduct $product, Exposure $year): Money
    {
        $sleeping = $year->surplus(StockPotential::of($product)->units);
        $cost = Money::zero();
        foreach (self::newestLots($product) as $lot) {
            $units = min($sleeping, $lot->remaining);
            $cost = $cost->add($lot->costOfLast($units));
            $sleeping -= $units;
        }

        return $cost;
    }

    /**
     * @return list<ReportedLot>
     */
    private static function newestLots(ReportedProduct $product): array
    {
        $lots = [];
        foreach ($product->stock as $stock) {
            if ($stock->offered && $stock->onHand > 0) {
                $lots = [...$lots, ...$stock->lots];
            }
        }
        usort($lots, static fn (ReportedLot $a, ReportedLot $b): int => $b->compareTo($a));

        return $lots;
    }
}
