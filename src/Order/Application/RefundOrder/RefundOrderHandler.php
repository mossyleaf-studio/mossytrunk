<?php

declare(strict_types=1);

namespace App\Order\Application\RefundOrder;

use App\Integration\Application\RefundsAtSource;
use App\Order\Domain\Exception\OrderRefundedAtSource;
use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use App\Stock\Application\SaleStock;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class RefundOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private SaleStock $stock,
        private ClockInterface $clock,
        private Transaction $transaction,
        private RefundsAtSource $refundsAtSource,
    ) {
    }

    public function __invoke(string $orderId): void
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        if (null === $order->lifecycle()->refundedAt() && null !== $this->refundsAtSource->of($order->source())) {
            throw new OrderRefundedAtSource($order->reference());
        }
        $refundedAt = $this->clock->now();

        $order->refund($refundedAt);
        $this->stock->takeBack($order, $refundedAt);
        $this->transaction->saveChanges();
    }
}
