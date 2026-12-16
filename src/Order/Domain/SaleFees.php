<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\Money;

final class SaleFees
{
    /**
     * @param iterable<ImportedSale> $sales
     */
    public static function total(iterable $sales): ?Money
    {
        $total = null;
        foreach ($sales as $sale) {
            $fee = $sale->fee();
            if (null === $fee) {
                return null;
            }
            $total = ($total ?? Money::zero())->add($fee);
        }

        return $total;
    }
}
