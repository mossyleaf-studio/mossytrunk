<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Taking;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockItem;
use Symfony\Component\Uid\Ulid;

final readonly class CountedGap
{
    public function __construct(
        private StockCheckRepository $checks,
        private LaterTakings $laterTakings,
    ) {
    }

    /**
     * @param list<array{Ulid, int}> $moments
     * @param list<string>           $own
     */
    public function shift(StockItem $stock, ItemKey $key, array $moments, array $own): void
    {
        $net = [];
        $counting = [];
        foreach ($moments as [$moment, $units]) {
            $check = $this->countingAfter($key, $moment);
            if (null !== $check) {
                $counting[(string) $check->id()] = $check;
                $net[(string) $check->id()] = ($net[(string) $check->id()] ?? 0) + $units;
            }
        }
        ksort($net);
        foreach ($net as $id => $units) {
            $this->shiftOn($stock, $key, $counting[$id], $units, $own);
        }
    }

    /**
     * @param list<string> $own
     */
    private function shiftOn(StockItem $stock, ItemKey $key, StockCheck $check, int $units, array $own): void
    {
        $later = $this->laterTakings->after($check, $key, $stock->product()->isSupply(), $own);
        if ($units > 0) {
            $this->widen($stock, $key, $check, $units, $later, $own);
        } elseif ($units < 0) {
            $this->narrow($stock, $key, $check, -$units, $later, $own);
        }
    }

    /**
     * @param list<Taking> $later
     * @param list<string> $own
     */
    private function widen(StockItem $stock, ItemKey $key, StockCheck $check, int $units, array $later, array $own): void
    {
        $explainedAgain = $check->widen($key, $units, array_sum(array_map(static fn (Taking $taking): int => $taking->quantity, $later)));
        foreach ($later as $laterTaking) {
            $share = min($explainedAgain, $laterTaking->quantity);
            $explainedAgain -= $share;
            if ($share < 1) {
                break;
            }
            if ($stock->countedAfter($laterTaking->countedSince())) {
                $this->shift($stock, $key, [[$laterTaking->countedSince(), $share]], $own);
                continue;
            }
            $stock->cancelWithdrawal($share);
        }
    }

    /**
     * @param list<Taking> $later
     * @param list<string> $own
     */
    private function narrow(StockItem $stock, ItemKey $key, StockCheck $check, int $units, array $later, array $own): void
    {
        $narrowing = $check->narrow($key, $units);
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
                $this->shift($stock, $key, [[$laterTaking->countedSince(), -$share]], $own);
                continue;
            }
            $stock->withdraw($share, $stock->product()->buyingPrice());
        }
    }

    private function countingAfter(ItemKey $key, Ulid $moment): ?StockCheck
    {
        $counting = array_filter($this->checks->countingProduct($key->productId), static fn (StockCheck $check): bool => $check->counts($key) && $check->id()->compare($moment) > 0);
        usort($counting, static fn (StockCheck $a, StockCheck $b): int => $a->id()->compare($b->id()));

        return $counting[0] ?? null;
    }
}
