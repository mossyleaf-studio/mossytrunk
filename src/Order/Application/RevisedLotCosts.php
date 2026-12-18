<?php

declare(strict_types=1);

namespace App\Order\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\LotRevision;
use App\Stock\Domain\StockItem;

final readonly class RevisedLotCosts
{
    public function __construct(private OrderRepository $orders)
    {
    }

    public function follow(StockItem $item, LotRevision $revision): void
    {
        $productId = $item->product()->id();
        $orders = [];
        foreach ([...$this->orders->selling($productId), ...$this->orders->using($productId)] as $order) {
            if (!$order->lifecycle()->isRefunded()) {
                $orders[spl_object_id($order)] = $order;
            }
        }
        array_map(static fn (Order $order): int => $order->recost(new ItemKey($productId, $item->variant()), $revision->newCostOf(...)), $orders);
    }
}
