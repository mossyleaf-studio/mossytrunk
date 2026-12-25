<?php

declare(strict_types=1);

namespace App\Order\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Stock\Application\SaleStock;

final readonly class OrderDeletion
{
    public function __construct(
        private OrderRepository $orders,
        private SaleStock $stock,
    ) {
    }

    public function delete(Order ...$orders): void
    {
        $this->stock->cancelSales(...$orders);
        foreach ($orders as $order) {
            $this->orders->remove($order);
        }
    }
}
