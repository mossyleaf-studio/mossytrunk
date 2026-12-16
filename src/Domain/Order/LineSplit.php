<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Order\Exception\EmptyOrder;
use App\Domain\Order\Exception\LineAlreadyIdentified;
use App\Domain\Order\Exception\SplitWorthLessThanLine;
use App\Domain\Order\Exception\UnknownProductChosen;
use App\Domain\Shared\Money;

final class LineSplit
{
    /**
     * @param non-empty-list<OrderLine> $lines
     * @param list<OrderedItem>         $items
     */
    public static function gap(array $lines, array $items): Money
    {
        foreach ($lines as $line) {
            if (!$line->sellsUnknownProduct()) {
                throw new LineAlreadyIdentified($line->label());
            }
        }
        if ([] === $items) {
            throw new EmptyOrder();
        }
        if (array_any($items, static fn (OrderedItem $ordered): bool => !$ordered->item->isKnown())) {
            throw new UnknownProductChosen();
        }
        $worth = Money::sum(array_map(static fn (OrderedItem $ordered): Money => $ordered->item->sellingPrice->multiply($ordered->quantity), $items));
        $paid = Money::sum(array_map(static fn (OrderLine $line): Money => $line->total(), $lines));
        $gap = $worth->subtract($paid);
        if ($gap->isNegative()) {
            throw new SplitWorthLessThanLine($lines[0]->label(), $worth, $paid);
        }

        return $gap;
    }
}
