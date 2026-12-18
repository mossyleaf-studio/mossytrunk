<?php

declare(strict_types=1);

namespace App\Order\Application;

use App\Order\Domain\OrderRepository;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\StockItem;

final readonly class MissingCosts
{
    public function __construct(private OrderRepository $orders)
    {
    }

    /**
     * @param list<StockItem> $items
     */
    public function fill(array $items): int
    {
        $costs = [];
        $productIds = [];
        foreach ($items as $item) {
            $unitCost = $item->firstPurchaseUnitCost();
            if (null !== $unitCost) {
                $productId = $item->product()->id();
                $productIds[(string) $productId] = $productId;
                $costs[] = [new ItemKey($productId, $item->variant()), $unitCost];
            }
        }

        if ([] === $costs) {
            return 0;
        }

        $filled = 0;
        foreach ($this->orders->missingCostsOf(array_values($productIds)) as $order) {
            foreach ($costs as [$key, $unitCost]) {
                $filled += $order->lineSet()->fillMissingCosts($key, $unitCost);
            }
        }

        return $filled;
    }
}
