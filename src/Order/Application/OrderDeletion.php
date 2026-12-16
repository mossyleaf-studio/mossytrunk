<?php

declare(strict_types=1);

namespace App\Order\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Stock\Application\StockKeeper;

final readonly class OrderDeletion
{
    public function __construct(
        private OrderRepository $orders,
        private StockKeeper $stock,
    ) {
    }

    public function delete(Order $order): void
    {
        $this->stock->cancelSale($order);
        $this->orders->remove($order);
    }
}
