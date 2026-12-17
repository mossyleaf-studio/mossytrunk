<?php

declare(strict_types=1);

namespace App\Stock\Domain;

final readonly class AbsorbedLots
{
    public function __construct(
        private StockLots $ledger,
        private StockItem $item,
    ) {
    }

    /**
     * @param list<StockLot> $lots
     */
    public function add(array $lots): void
    {
        foreach ($lots as $lot) {
            $copy = $lot->copyFor($this->item);
            $orderId = $copy->sourceId();
            $kept = null === $orderId ? null : $this->ledger->lotFrom($orderId);
            if (null === $orderId || null === $kept) {
                $this->ledger->add($copy);
                continue;
            }
            $this->ledger->remove($kept);
            $joined = StockLot::mergedFrom($this->item, $copy, $kept, $orderId);
            $joined->countedFrom($copy->receivedWith()->compare($kept->receivedWith()) <= 0 ? $copy->receivedWith() : $kept->receivedWith());
            $this->ledger->add($joined);
        }
    }
}
