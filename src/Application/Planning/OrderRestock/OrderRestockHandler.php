<?php

declare(strict_types=1);

namespace App\Application\Planning\OrderRestock;

use App\Application\Transaction;
use App\Domain\Planning\PlacedOrder;
use App\Domain\Planning\RestockRepository;
use App\Domain\Purchasing\SupplierOrderRepository;
use App\Domain\Purchasing\SupplierRepository;
use Symfony\Component\Uid\Ulid;

final readonly class OrderRestockHandler
{
    public function __construct(
        private RestockRepository $restocks,
        private SupplierOrderRepository $supplierOrders,
        private SupplierRepository $suppliers,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $restockId, string $supplierOrderId): void
    {
        $restock = $this->restocks->get(Ulid::fromString($restockId));
        $order = $this->supplierOrders->get(Ulid::fromString($supplierOrderId));
        $restock->orderedThrough(
            new PlacedOrder($order->id(), $order->supplier()->id(), $order->orderedOn()),
            $this->suppliers->get($restock->supplierId())->name(),
        );
        $this->transaction->commit();
    }
}
