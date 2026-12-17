<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Order\Domain\Taking;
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
        return array_sum(array_map(static fn (Taking $taking): int => $taking->quantity, $this->after($check, $key, $supply, $own)));
    }

    /**
     * @param list<string> $own
     *
     * @return list<Taking>
     */
    public function after(StockCheck $check, ItemKey $key, bool $supply, array $own): array
    {
        $takings = [];
        foreach ($supply ? $this->orders->using($key->productId) : $this->orders->selling($key->productId) as $order) {
            array_push($takings, ...$this->takingsOf($order, $check, $key, $own));
        }
        usort($takings, static fn (Taking $a, Taking $b): int => $a->takenWith->compare($b->takenWith));

        return $takings;
    }

    /**
     * @param list<string> $own
     *
     * @return list<Taking>
     */
    private function takingsOf(Order $order, StockCheck $check, ItemKey $key, array $own): array
    {
        if (!$check->eventId()->equals($order->eventId())) {
            return [];
        }
        $takings = [];
        foreach ([...$order->lines(), ...$order->supplies()] as $line) {
            if (!$line->isFor($key)) {
                continue;
            }
            foreach ($line->takings()->entries() as $taking) {
                if ($taking->takenWith->compare($check->id()) > 0 && !\in_array((string) $taking->takenWith, $own, true) && $check->covers($key, $taking->takenWith, $taking->item)) {
                    $takings[] = $taking;
                }
            }
        }

        return $takings;
    }
}
