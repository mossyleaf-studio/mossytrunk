<?php

declare(strict_types=1);

namespace App\Domain\Product;

use App\Domain\Shared\Money;

final class PriceHistoryLookup
{
    /**
     * @param list<SellingPriceChange> $history sorted by date
     */
    public static function at(array $history, \DateTimeImmutable $moment, Money $current): Money
    {
        $price = [] === $history ? $current : $history[0]->price();
        foreach ($history as $change) {
            if ($change->since() > $moment) {
                break;
            }
            $price = $change->price();
        }

        return $price;
    }
}
