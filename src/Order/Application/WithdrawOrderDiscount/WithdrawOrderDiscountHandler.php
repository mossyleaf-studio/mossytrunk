<?php

declare(strict_types=1);

namespace App\Order\Application\WithdrawOrderDiscount;

use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class WithdrawOrderDiscountHandler
{
    public function __construct(
        private OrderRepository $orders,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId, string $ruleId): void
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        $order->discounts()->withdraw(Ulid::fromString($ruleId));
        $this->transaction->saveChanges();
    }
}
