<?php

declare(strict_types=1);

namespace App\Order\Application\GrantOrderDiscount;

use App\Discount\Domain\DiscountRuleRepository;
use App\Order\Application\OrderCharges;
use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class GrantOrderDiscountHandler
{
    public function __construct(
        private OrderRepository $orders,
        private DiscountRuleRepository $rules,
        private OrderCharges $charges,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId, string $ruleId): void
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        $order->grantDiscount($this->rules->get(Ulid::fromString($ruleId))->grantOn(...), $this->charges);
        $this->transaction->commit();
    }
}
