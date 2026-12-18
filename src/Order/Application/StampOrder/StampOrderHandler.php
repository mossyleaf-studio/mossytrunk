<?php

declare(strict_types=1);

namespace App\Order\Application\StampOrder;

use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class StampOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId, int $postageCents): void
    {
        $this->orders->get(Ulid::fromString($orderId))->stamp(Money::cents($postageCents));
        $this->transaction->saveChanges();
    }
}
