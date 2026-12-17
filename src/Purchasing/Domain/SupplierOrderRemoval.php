<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

use App\Purchasing\Domain\Exception\SupplierOrderAlreadyReceived;

final readonly class SupplierOrderRemoval
{
    public function __construct(private SupplierOrderRepository $orders)
    {
    }

    public function remove(SupplierOrder $order): void
    {
        if ($order->isReceived()) {
            throw new SupplierOrderAlreadyReceived($order->reference());
        }

        $this->orders->remove($order);
    }
}
