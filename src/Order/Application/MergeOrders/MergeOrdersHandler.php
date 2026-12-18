<?php

declare(strict_types=1);

namespace App\Order\Application\MergeOrders;

use App\Order\Application\OrderCharges;
use App\Order\Domain\OrderMerge;
use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class MergeOrdersHandler
{
    public function __construct(
        private OrderRepository $orders,
        private OrderMerge $merge,
        private OrderCharges $charges,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId, string $absorbedOrderId): void
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        $absorbed = $this->orders->get(Ulid::fromString($absorbedOrderId));

        $this->merge->absorb($order, $absorbed, $this->charges);
        $this->orders->remove($absorbed);
        $this->transaction->saveChanges();
    }
}
