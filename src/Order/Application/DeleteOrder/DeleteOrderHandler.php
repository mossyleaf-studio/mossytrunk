<?php

declare(strict_types=1);

namespace App\Order\Application\DeleteOrder;

use App\Order\Application\OrderDeletion;
use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private OrderDeletion $deletion,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId): void
    {
        $this->deletion->delete($this->orders->get(Ulid::fromString($orderId)));
        $this->transaction->saveChanges();
    }
}
