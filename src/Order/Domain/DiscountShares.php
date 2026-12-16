<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CostAllocation;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;

final class DiscountShares
{
    /**
     * @param list<AppliedDiscount> $discounts
     * @param list<OrderLine>       $lines
     *
     * @return list<Money>
     */
    public static function of(array $discounts, array $lines): array
    {
        $totals = array_map(static fn (OrderLine $line): Money => $line->total(), $lines);
        $shares = array_map(static fn (): Money => Money::zero(), $lines);
        $sharedByAll = Money::zero();
        foreach ($discounts as $discount) {
            $covered = self::coveredAmounts($discount->covers, $lines);
            if (!Money::sum($covered)->isPositive()) {
                $sharedByAll = $sharedByAll->add($discount->amount);
                continue;
            }
            $shares = self::added($shares, CostAllocation::proportionally($discount->amount, $covered));
        }

        return self::added($shares, CostAllocation::proportionally($sharedByAll, $totals));
    }

    /**
     * @param list<CoveredUnits> $covers
     * @param list<OrderLine>    $lines
     *
     * @return list<Money>
     */
    private static function coveredAmounts(array $covers, array $lines): array
    {
        $left = array_map(static fn (CoveredUnits $cover): int => $cover->quantity, $covers);
        $amounts = [];
        foreach ($lines as $line) {
            $units = 0;
            $productId = $line->productId();
            $key = null === $productId ? null : new ItemKey($productId, $line->variant());
            foreach ($covers as $index => $cover) {
                $taken = null !== $key && $cover->isFor($key) ? min($left[$index], $line->quantity() - $units) : 0;
                $units += $taken;
                $left[$index] -= $taken;
            }
            $amounts[] = $line->unitPrice()->multiply($units);
        }

        return $amounts;
    }

    /**
     * @param list<Money> $shares
     * @param list<Money> $more
     *
     * @return list<Money>
     */
    private static function added(array $shares, array $more): array
    {
        return array_map(static fn (Money $share, Money $extra): Money => $share->add($extra), $shares, $more);
    }
}
