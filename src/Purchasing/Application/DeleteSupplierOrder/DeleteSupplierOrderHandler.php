<?php

declare(strict_types=1);

namespace App\Purchasing\Application\DeleteSupplierOrder;

use App\Purchasing\Domain\SupplierOrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteSupplierOrderHandler
{
    public function __construct(
        private SupplierOrderRepository $orders,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId): void
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        $order->assertStillOrdered();
        $this->orders->remove($order);
        $this->transaction->commit();
    }
}
