<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\StockCheck;

final readonly class LaterTakings
{
    public function __construct(private OrderRepository $orders)
    {
    }

    /**
     * @param list<string> $own
     */
    public function unitsAfter(StockCheck $check, ItemKey $key, bool $supply, array $own): int
    {
        $units = 0;
        foreach ($supply ? $this->orders->using($key->productId) : $this->orders->selling($key->productId) as $order) {
            $units += $this->unitsOf($order, $check, $key, $own);
        }

        return $units;
    }

    /**
     * @param list<string> $own
     */
    private function unitsOf(Order $order, StockCheck $check, ItemKey $key, array $own): int
    {
        if (!$check->eventId()->equals($order->eventId())) {
            return 0;
        }
        $units = 0;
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

        return $units;
    }
}
