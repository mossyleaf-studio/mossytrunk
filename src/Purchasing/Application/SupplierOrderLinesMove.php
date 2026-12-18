<?php

declare(strict_types=1);

namespace App\Purchasing\Application;

use App\Purchasing\Domain\SupplierOrderRepository;
use App\Shared\Application\MovedItemFollower;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\SellableItem;

final readonly class SupplierOrderLinesMove implements MovedItemFollower
{
    public function __construct(private SupplierOrderRepository $orders)
    {
    }

    public function followMove(ItemKey $from, SellableItem $to): void
    {
        foreach ($this->orders->listing($from->productId) as $order) {
            $order->moveItem($from, $to);
        }
    }
}
