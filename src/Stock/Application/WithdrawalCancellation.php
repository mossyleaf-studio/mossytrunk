<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockItem;
use Symfony\Component\Uid\Ulid;

final readonly class WithdrawalCancellation
{
    public function __construct(
        private StockCheckRepository $checks,
        private OrderRepository $orders,
    ) {
    }

    public function cancel(StockItem $stock, ?Ulid $eventId, Ulid $withdrawnWith, int $quantity): void
    {
        $key = new ItemKey($stock->product()->id(), $stock->variant());
        $toStock = $quantity - $this->release($stock, $eventId, $key, $withdrawnWith, $quantity);
        if ($toStock > 0 && !$stock->countedAfter($withdrawnWith)) {
            $stock->cancelWithdrawal($toStock);
        }
    }

    private function release(StockItem $stock, ?Ulid $eventId, ItemKey $key, Ulid $withdrawnWith, int $quantity): int
    {
        $explaining = null === $eventId ? [] : array_filter($this->checks->ofEvent($eventId), static fn (StockCheck $check): bool => $check->id()->compare($withdrawnWith) < 0);
        $orders = [] === $explaining ? [] : $this->ordersOf($stock, $key);
        $released = 0;
        foreach ($explaining as $check) {
            $released += $check->release($key, $this->unitsAfter($check, $orders, $key, $withdrawnWith), $quantity - $released);
        }

        return $released;
    }

    /**
     * @return list<Order>
     */
    private function ordersOf(StockItem $stock, ItemKey $key): array
    {
        return $stock->product()->isSupply() ? $this->orders->using($key->productId) : $this->orders->selling($key->productId);
    }

    /**
     * @param list<Order> $orders
     */
    private function unitsAfter(StockCheck $check, array $orders, ItemKey $key, Ulid $except): int
    {
        $units = 0;
        foreach ($orders as $order) {
            if (!$check->eventId()->equals($order->eventId())) {
                continue;
            }
            foreach ([...$order->lines(), ...$order->supplies()] as $line) {
                if ($line->isFor($key) && $line->takenWith()->compare($check->id()) > 0 && !$line->takenWith()->equals($except)) {
                    $units += $line->quantity();
                }
            }
        }

        return $units;
    }
}
