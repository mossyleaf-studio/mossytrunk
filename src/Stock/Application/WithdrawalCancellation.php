<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Order\Domain\Taking;
use App\Order\Domain\Takings;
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

    public function cancel(StockItem $stock, ?Ulid $eventId, Takings $takings): void
    {
        $key = new ItemKey($stock->product()->id(), $stock->variant());
        $others = array_map(static fn (Taking $taking): string => (string) $taking->takenWith, $takings->entries());
        foreach (array_reverse($takings->entries()) as $taking) {
            $toStock = $taking->quantity - $this->release($stock, $eventId, $key, $taking, $others);
            if ($toStock > 0 && !$stock->countedAfter($taking->takenWith)) {
                $stock->cancelWithdrawal($toStock);
            }
        }
    }

    /**
     * @param list<string> $own
     */
    private function release(StockItem $stock, ?Ulid $eventId, ItemKey $key, Taking $taking, array $own): int
    {
        $explaining = null === $eventId ? [] : array_filter($this->checks->ofEvent($eventId), static fn (StockCheck $check): bool => $check->id()->compare($taking->takenWith) < 0);
        $orders = [] === $explaining ? [] : $this->ordersOf($stock, $key);
        $released = 0;
        foreach ($explaining as $check) {
            $released += $check->release($key, $this->unitsAfter($check, $orders, $key, $own), $taking->quantity - $released);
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
     * @param list<Order>  $orders
     * @param list<string> $own
     */
    private function unitsAfter(StockCheck $check, array $orders, ItemKey $key, array $own): int
    {
        $units = 0;
        foreach ($orders as $order) {
            if (!$check->eventId()->equals($order->eventId())) {
                continue;
            }
            foreach ([...$order->lines(), ...$order->supplies()] as $line) {
                if (!$line->isFor($key)) {
                    continue;
                }
                foreach ($line->takings()->entries() as $taking) {
                    if ($taking->takenWith->compare($check->id()) > 0 && !\in_array((string) $taking->takenWith, $own, true)) {
                        $units += $taking->quantity;
                    }
                }
            }
        }

        return $units;
    }
}
