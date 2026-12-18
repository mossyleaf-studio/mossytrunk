<?php

declare(strict_types=1);

namespace App\Purchasing\Application\MergeSupplierOrders;

use App\Planning\Application\OrderedRestocks;
use App\Purchasing\Application\SupplierOrderStock;
use App\Purchasing\Domain\SupplierOrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class MergeSupplierOrdersHandler
{
    public function __construct(
        private SupplierOrderRepository $orders,
        private SupplierOrderStock $stock,
        private OrderedRestocks $restocks,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId, string $absorbedOrderId): void
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        $absorbed = $this->orders->get(Ulid::fromString($absorbedOrderId));
        $order->absorb($absorbed);
        $this->stock->moveInto($absorbed, $order);
        $this->restocks->moveInto($absorbed, $order);
        $this->orders->remove($absorbed);
        $this->transaction->saveChanges();
    }
}
