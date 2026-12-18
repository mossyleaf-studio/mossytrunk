<?php

declare(strict_types=1);

namespace App\Order\Application\DeleteOrders;

use App\Order\Application\OrderDeletion;
use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteOrdersHandler
{
    public function __construct(
        private OrderRepository $orders,
        private OrderDeletion $deletion,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(DeleteOrders $command): int
    {
        $orders = $this->orders->getMany(array_map(Ulid::fromString(...), array_values(array_unique($command->orderIds))));
        foreach ($orders as $order) {
            $this->deletion->delete($order);
        }
        $this->transaction->saveChanges();

        return \count($orders);
    }
}
