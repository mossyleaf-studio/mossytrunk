<?php

declare(strict_types=1);

namespace App\Order\Application\UncheckOrder;

use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class UncheckOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId): void
    {
        $this->orders->get(Ulid::fromString($orderId))->lifecycle()->uncheck();
        $this->transaction->saveChanges();
    }
}
