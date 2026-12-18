<?php

declare(strict_types=1);

namespace App\Order\Application\RemoveOrderSupply;

use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use App\Stock\Application\StockKeeper;
use Symfony\Component\Uid\Ulid;

final readonly class RemoveOrderSupplyHandler
{
    public function __construct(
        private OrderRepository $orders,
        private StockKeeper $stock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId, string $supplyLineId): void
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        $this->stock->giveBack($order->eventId(), $order->supplySet()->remove(Ulid::fromString($supplyLineId)));
        $this->transaction->commit();
    }
}
