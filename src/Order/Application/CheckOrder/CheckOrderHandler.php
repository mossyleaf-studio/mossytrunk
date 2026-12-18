<?php

declare(strict_types=1);

namespace App\Order\Application\CheckOrder;

use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class CheckOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId): void
    {
        $this->orders->get(Ulid::fromString($orderId))->lifecycle()->check($this->clock->now());
        $this->transaction->saveChanges();
    }
}
