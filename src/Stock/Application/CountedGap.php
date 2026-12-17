<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Taking;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockItem;

final readonly class CountedGap
{
    public function __construct(
        private StockCheckRepository $checks,
        private LaterTakings $laterTakings,
    ) {
    }

    /**
     * @param list<string> $own
     */
    public function widen(StockItem $stock, ItemKey $key, Taking $taking, int $units, array $own): void
    {
        $counting = array_filter($this->checks->countingProduct($key->productId), static fn (StockCheck $check): bool => $check->counts($key) && $check->id()->compare($taking->takenWith) > 0);
        usort($counting, static fn (StockCheck $a, StockCheck $b): int => $a->id()->compare($b->id()));
        $check = $counting[0] ?? null;
        if (null === $check) {
            return;
        }

        $explainedAgain = $check->widen($key, $units, $this->laterTakings->unitsAfter($check, $key, $stock->product()->isSupply(), $own));
        if ($explainedAgain > 0) {
            $stock->cancelWithdrawal($explainedAgain);
        }
    }
}
