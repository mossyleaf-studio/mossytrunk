<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderRepository;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class MovedTakings
{
    public function __construct(
        private StockRepository $stock,
        private OrderRepository $orders,
    ) {
    }

    public function beforeAbsorbing(ItemKey $source, ItemKey $target): void
    {
        $from = $this->stock->find($source->productId, $source->variant);
        $to = $this->stock->find($target->productId, $target->variant);
        if (null === $from || null === $to) {
            return;
        }

        $moment = new Ulid();
        $this->recount($source, $from, $to, $moment);
        $this->recount($target, $to, $from, $moment);
    }

    private function recount(ItemKey $key, StockItem $own, StockItem $other, Ulid $moment): void
    {
        $uncounted = static fn (Ulid $since): bool => $other->countedAfter($since) && !$own->countedAfter($since);
        foreach ($this->orders->selling($key->productId) as $order) {
            foreach (array_filter($order->lines(), static fn (OrderLine $line): bool => $line->isFor($key)) as $line) {
                $line->countedFrom($uncounted, $moment);
            }
        }
    }
}
