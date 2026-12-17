<?php

declare(strict_types=1);

namespace App\Stock\Application;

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
        private LaterTakings $laterTakings,
        private CountedGap $countedGap,
    ) {
    }

    public function cancel(StockItem $stock, ?Ulid $eventId, Takings $takings, int $returnedAndKept = 0): void
    {
        $key = new ItemKey($stock->product()->id(), $stock->variant());
        $others = array_map(static fn (Taking $taking): string => (string) $taking->takenWith, $takings->entries());
        foreach ($takings->newestFirst() as $taking) {
            $toStock = $taking->quantity - $this->release($stock, $eventId, $key, $taking, $others);
            if ($toStock < 1) {
                continue;
            }
            if (!$stock->countedAfter($taking->takenWith)) {
                $stock->cancelWithdrawal($toStock);
                continue;
            }
            $kept = min($toStock, $returnedAndKept);
            $returnedAndKept -= $kept;
            if ($toStock > $kept) {
                $this->countedGap->widen($stock, $key, $taking, $toStock - $kept, $others);
            }
        }
    }

    /**
     * @param list<string> $own
     */
    private function release(StockItem $stock, ?Ulid $eventId, ItemKey $key, Taking $taking, array $own): int
    {
        $explaining = null === $eventId ? [] : array_filter($this->checks->ofEvent($eventId), static fn (StockCheck $check): bool => $check->id()->compare($taking->takenWith) < 0);
        $released = 0;
        foreach ($explaining as $check) {
            $released += $check->release($key, $this->laterTakings->unitsAfter($check, $key, $stock->product()->isSupply(), $own), $taking->quantity - $released);
        }

        return $released;
    }
}
