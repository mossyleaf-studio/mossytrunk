<?php

declare(strict_types=1);

namespace App\Order\Application\RecomputeOrderCharges;

use App\Order\Application\OrderCharges;
use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class RecomputeOrderChargesHandler
{
    public function __construct(
        private OrderRepository $orders,
        private OrderCharges $charges,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param list<string> $orderIds
     */
    public function __invoke(array $orderIds): int
    {
        $orders = $this->orders->getMany(array_map(Ulid::fromString(...), array_values(array_unique($orderIds))));
        foreach ($orders as $order) {
            $order->recomputeCharges($this->charges);
        }
        $this->transaction->saveChanges();

        return \count($orders);
    }
}
