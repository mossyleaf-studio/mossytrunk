<?php

declare(strict_types=1);

namespace App\Order\Application\DeleteOrders;

use App\Order\Application\OrderDeletion;
use App\Order\Domain\DeletionSelection;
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
        $orders = $this->orders->getMany(array_map(Ulid::fromString(...), new DeletionSelection($command->orderIds)->orderIds));
        $this->deletion->delete(...$orders);
        $this->transaction->saveChanges();

        return \count($orders);
    }
}
