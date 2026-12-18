<?php

declare(strict_types=1);

namespace App\Planning\Application\OrderRestock;

use App\Purchasing\Domain\SupplierOrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class OrderRestockHandler
{
    public function __construct(
        private SupplierOrderRepository $supplierOrders,
        private RestockOrdering $ordering,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $restockId, string $supplierOrderId): void
    {
        $this->ordering->link($restockId, $this->supplierOrders->get(Ulid::fromString($supplierOrderId)));
        $this->transaction->saveChanges();
    }
}
