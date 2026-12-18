<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Taking;
use App\Order\Domain\Takings;
use App\Shared\Domain\ItemKey;
use App\Stock\Domain\ReturnedUnits;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckLine;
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

    /**
     * @param list<ReturnedUnits> $keptReturns
     */
    public function cancel(StockItem $stock, ?Ulid $eventId, Takings $takings, array $keptReturns = []): void
    {
        $key = new ItemKey($stock->product()->id(), $stock->variant());
        $others = array_map(static fn (Taking $taking): string => (string) $taking->takenWith, $takings->entries());
        $moments = [];
        foreach ($takings->newestFirst() as $taking) {
            $toStock = $taking->quantity - $this->release($stock, $eventId, $key, $taking, $others);
            if ($toStock < 1) {
                continue;
            }
            if ($stock->countedAfter($taking->countedSince())) {
                $moments[] = [$taking, $toStock];
                continue;
            }
            $stock->cancelWithdrawal($toStock);
        }
        $this->countedGap->shift($stock, $key, [...$moments, ...$this->narrowings($keptReturns, array_sum(array_column($moments, 1)))], $others);
    }

    /**
     * @param list<ReturnedUnits> $keptReturns
     *
     * @return list<array{Taking, int}>
     */
    private function narrowings(array $keptReturns, int $capacity): array
    {
        $narrowings = [];
        foreach ($keptReturns as $return) {
            $units = min($return->quantity, $capacity);
            $capacity -= $units;
            $narrowings[] = [new Taking($return->receivedWith, $return->quantity), -$units];
        }

        return $narrowings;
    }

    /**
     * @param list<string> $own
     */
    private function release(StockItem $stock, ?Ulid $eventId, ItemKey $key, Taking $taking, array $own): int
    {
        $explaining = null === $eventId ? [] : array_filter($this->checks->ofEvent($eventId), static fn (StockCheck $check): bool => $check->id()->compare($taking->takenWith) < 0 && $check->covers($key, $taking->takenWith, $taking->item));
        $released = 0;
        foreach ($explaining as $check) {
            $released += $check->release($key, $taking->takenWith, $taking->item, fn (StockCheckLine $line): int => $this->laterTakings->unitsAfter($check, $key, $stock->product()->isSupply(), $own, $line), $taking->quantity - $released);
        }

        return $released;
    }
}
