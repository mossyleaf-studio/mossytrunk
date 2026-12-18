<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Taking;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckLine;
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
     * @param list<array{Taking, int}> $moments
     * @param list<string>             $own
     */
    public function shift(StockItem $stock, ItemKey $key, array $moments, array $own): void
    {
        $net = [];
        $counting = [];
        foreach ($moments as [$taking, $units]) {
            $found = $this->countingAfter($key, $taking);
            if (null !== $found) {
                $id = \sprintf('%s|%s', $found[0]->id(), $found[1]->id());
                $counting[$id] = $found;
                $net[$id] = ($net[$id] ?? 0) + $units;
            }
        }
        ksort($net);
        foreach ($net as $id => $units) {
            $this->shiftOn($stock, $key, $counting[$id][0], $counting[$id][1], $units, $own);
        }
    }

    /**
     * @param list<string> $own
     */
    private function shiftOn(StockItem $stock, ItemKey $key, StockCheck $check, StockCheckLine $line, int $units, array $own): void
    {
        $later = $this->laterTakings->after($check, $key, $stock->product()->isSupply(), $own, $line);
        if ($units > 0) {
            $this->widen($stock, $key, $line, $units, $later, $own);
        } elseif ($units < 0) {
            $this->narrow($stock, $key, $line, -$units, $later, $own);
        }
    }

    /**
     * @param list<Taking> $later
     * @param list<string> $own
     */
    private function widen(StockItem $stock, ItemKey $key, StockCheckLine $line, int $units, array $later, array $own): void
    {
        $explainedAgain = $line->widen($units, array_sum(array_map(static fn (Taking $taking): int => $taking->quantity, $later)));
        foreach ($later as $laterTaking) {
            $share = min($explainedAgain, $laterTaking->quantity);
            $explainedAgain -= $share;
            if ($share < 1) {
                break;
            }
            if ($stock->countedAfter($laterTaking->countedSince())) {
                $this->shift($stock, $key, [[$laterTaking, $share]], $own);
                continue;
            }
            $stock->cancelWithdrawal($share);
        }
    }

    /**
     * @param list<Taking> $later
     * @param list<string> $own
     */
    private function narrow(StockItem $stock, ItemKey $key, StockCheckLine $line, int $units, array $later, array $own): void
    {
        $narrowing = $line->narrow($units);
        $kept = $narrowing->stillExplained;
        $released = $narrowing->released;
        foreach ($later as $laterTaking) {
            $skipped = min($kept, $laterTaking->quantity);
            $kept -= $skipped;
            $share = min($released, $laterTaking->quantity - $skipped);
            $released -= $share;
            if ($share < 1) {
                continue;
            }
            if ($stock->countedAfter($laterTaking->countedSince())) {
                $this->shift($stock, $key, [[$laterTaking, -$share]], $own);
                continue;
            }
            $stock->withdraw($share, $stock->product()->buyingPrice());
        }
    }

    /**
     * @return array{StockCheck, StockCheckLine}|null
     */
    private function countingAfter(ItemKey $key, Taking $taking): ?array
    {
        $counting = [];
        foreach ($this->checks->countingProduct($key->productId) as $check) {
            $line = $check->lineCounting($key, $taking->takenWith, $taking->item);
            if (null !== $line && $check->id()->compare($taking->countedSince()) > 0) {
                $counting[] = [$check, $line];
            }
        }
        usort($counting, static fn (array $a, array $b): int => $a[0]->id()->compare($b[0]->id()));

        return $counting[0] ?? null;
    }
}
