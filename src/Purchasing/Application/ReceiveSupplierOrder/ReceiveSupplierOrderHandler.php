<?php

declare(strict_types=1);

namespace App\Purchasing\Application\ReceiveSupplierOrder;

use App\Purchasing\Application\SupplierOrderStock;
use App\Purchasing\Domain\SupplierOrderRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class ReceiveSupplierOrderHandler
{
    public function __construct(
        private SupplierOrderRepository $orders,
        private SupplierOrderStock $stock,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param array<string, int> $receivedQuantities
     */
    public function __invoke(string $orderId, array $receivedQuantities): void
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        $order->receive($receivedQuantities, $this->clock->now());
        $this->stock->follow($order);
        $this->transaction->saveChanges();
    }
}
