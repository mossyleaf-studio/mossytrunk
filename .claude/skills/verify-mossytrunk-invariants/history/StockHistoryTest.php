<?php

declare(strict_types=1);

namespace MossytrunkInvariants\History;

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/Generated.php';
require_once __DIR__.'/Shelf.php';

final class StockHistoryTest extends TestCase
{
    public function testTheUnitsOnHandAreWhatCameInMinusWhatWentOut(): void
    {
        $this->assertNoFailure(Generated::firstFailure($this->history(...), fn (array $steps): ?string => $this->unitsProblem($steps, false)));
    }

    public function testKnownFindingMergingParcelsAfterAMove(): void
    {
        $finding = Generated::firstFailure(fn (): array => $this->history(['receive parcel', 'receive parcel', 'place', 'move', 'merge parcels', 'merge parcels']), fn (array $steps): ?string => $this->unitsProblem($steps, true));
        self::assertNotNull($finding, 'MENDED: merging parcels after a product was moved now keeps its units. Remove this test and the second argument of unitsProblem().');
        fwrite(\STDOUT, "\nKNOWN FINDING, merging parcels after a product was moved\n{$finding}\n");
    }

    public function testTheCostOfTheUnitsSoldAndLeftIsWhatWasPaid(): void
    {
        $this->assertNoFailure(Generated::firstFailure(fn (): array => $this->history(['restock', 'place', 'use sleeves on']), $this->costProblem(...)));
    }

    public function testDeletingAnOrderLeavesTheStockAsIfItHadNeverBeenPlaced(): void
    {
        $this->assertNoFailure(Generated::firstFailure($this->historyThatDeletes(...), $this->deletionProblem(...)));
    }

    public function testDeletingAnOrderThatExplainedAClassedGapReopensItsUnits(): void
    {
        $shelf = $this->played([
            ['restock', 'sticker', 10, 1_000],
            ['place', 0, 'Lyon', 'sticker', 2],
            ['count', 'Lyon', 'sticker', 5],
            ['place', 1, 'Lyon', 'sticker', 2],
            ['class the gap', 'Lyon', 'sticker'],
            ['delete', 1],
        ]);

        self::assertSame([5, 2], [$shelf->contents(false)['sticker'][0], $shelf->unexplained('Lyon', 'sticker')]);
    }

    public function testDeletingAnOrderThatShapedAGapChangesWhatALaterOrderExplained(): void
    {
        $shelf = $this->played([
            ['restock', 'sticker', 10, 1_000],
            ['place', 0, 'Lyon', 'sticker', 2],
            ['count', 'Lyon', 'sticker', 8],
            ['place', 1, 'Lyon', 'sticker', 1],
            ['delete', 0],
        ]);

        self::assertSame([8, 1], [$shelf->contents(false)['sticker'][0], $shelf->unexplained('Lyon', 'sticker')]);
    }

    public function testDeletingAnOrderDoesNotGiveBackUnitsALaterInventoryAlreadyCounted(): void
    {
        $shelf = $this->played([
            ['restock', 'sticker', 10, 1_000],
            ['place', 0, 'Lyon', 'sticker', 2],
            ['count', 'Lyon', 'sticker', 7],
            ['place', 1, 'Lyon', 'sticker', 2],
            ['count', 'Lyon', 'sticker', 6],
            ['delete', 0],
        ]);

        self::assertSame(6, $shelf->contents(false)['sticker'][0]);
    }

    public function testDeletingAMergedOrderCountedByALaterInventoryLeavesTheCount(): void
    {
        $shelf = $this->played([
            ['restock', 'sticker', 10, 1_000], ['restock', 'shirt S', 10, 1_000],
            ['place', 0, 'Lyon', 'sticker', 1], ['place', 1, 'Lyon', 'shirt S', 2],
            ['count', 'Lyon', 'sticker', 9], ['count', 'Lyon', 'shirt S', 8],
            ['merge orders', 0, 1], ['delete', 0],
        ]);

        self::assertSame([9, 8], [$shelf->contents(false)['sticker'][0], $shelf->contents(false)['shirt S'][0]]);
    }

    public function testDeletingAMergedOrderWhoseSuppliesWereCountedByALaterInventoryLeavesTheCount(): void
    {
        $shelf = $this->played([
            ['restock', 'sleeve', 100, 1_000], ['restock', 'sticker', 10, 1_000],
            ['place', 0, 'Lyon', 'sticker', 1], ['place', 1, 'Lyon', 'sticker', 1], ['use sleeves on', 1, 3],
            ['count', 'Lyon', 'sleeve', 97],
            ['merge orders', 0, 1], ['delete', 0],
        ]);

        self::assertSame(97, $shelf->contents(false)['sleeve'][0]);
    }

    public function testDeletingAnOrderThatAbsorbedALineAfterAnInventoryGivesBackOnlyTheAbsorbedUnit(): void
    {
        $shelf = $this->played([
            ['restock', 'sticker', 10, 1_000],
            ['place', 0, 'Lyon', 'sticker', 1],
            ['count', 'Lyon', 'sticker', 9],
            ['place', 1, 'Lyon', 'sticker', 1],
            ['merge orders', 0, 1], ['delete', 0],
        ]);

        self::assertSame(9, $shelf->contents(false)['sticker'][0]);
    }

    public function testCancellingAReturnMovedWithItsVariantAfterAnInventoryLeavesTheCount(): void
    {
        $shelf = $this->played([
            ['restock', 'shirt S', 10, 1_000], ['place', 0, 'Lyon', 'shirt S', 4], ['refund', 0],
            ['count', 'Lyon', 'shirt S', 10],
            ['move', 'shirt S', 'shirt M'], ['delete', 0],
        ]);

        self::assertSame(10, $shelf->contents(false)['shirt M'][0]);
    }

    public function testDeletingARefundedOrderBetweenTwoInventoriesNarrowsTheSecondGap(): void
    {
        $shelf = $this->played([
            ['place', 0, 'Lyon', 'shirt S', 5], ['count', 'Lyon', 'shirt S', 2], ['refund', 0],
            ['count', 'Lyon', 'shirt S', 5], ['place', 1, 'Lyon', 'shirt S', 5], ['delete', 0],
        ]);

        self::assertSame(0, $shelf->contents(false)['shirt S'][0]);
    }

    public function testDeletingAnOrderAfterAnInventoryThatCountedAnItemMovedOntoItGivesItsUnitBack(): void
    {
        $shelf = $this->played([
            ['place', 0, 'Lyon', 'shirt S', 1], ['count', 'Lyon', 'print', 1],
            ['move', 'shirt S', 'print'], ['delete', 0],
        ]);

        self::assertSame(1, $shelf->contents(false)['print'][0]);
    }

    public function testDeletingAnOrderOfAMovedItemWidensTheFirstInventoryThatCountedItAfterTheMove(): void
    {
        $shelf = $this->played([
            ['restock', 'print', 5, 1_000], ['restock', 'shirt S', 3, 1_000],
            ['place', 0, 'Lyon', 'shirt S', 1], ['count', 'Lyon', 'print', 5],
            ['move', 'shirt S', 'print'], ['count', 'Lyon', 'print', 4],
            ['place', 1, 'Lyon', 'print', 3], ['delete', 0],
        ]);

        self::assertSame(4, $shelf->contents(false)['print'][0]);
    }

    /**
     * @param list<array<mixed>> $steps
     */
    private function played(array $steps): Shelf
    {
        $shelf = $this->shelf();
        foreach ($steps as $step) {
            $shelf->apply($step);
        }

        return $shelf;
    }

    /**
     * @param list<string>|null $kinds
     *
     * @return list<array<mixed>>
     */
    private function history(?array $kinds = null): array
    {
        $kinds ??= ['restock', 'place', 'place', 'place', 'use sleeves on', 'take the sleeves off', 'refund', 'delete', 'count', 'class the gap', 'receive parcel', 'correct parcel', 'merge parcels', 'move'];
        $steps = [];
        for ($length = mt_rand(2, 12), $number = 0; $number < $length; ++$number) {
            $steps[] = $this->step($kinds[mt_rand(0, \count($kinds) - 1)], $number);
        }

        return $steps;
    }

    /**
     * @param list<string>|null $kinds
     *
     * @return list<array<mixed>>
     */
    private function historyThatDeletes(?array $kinds = null): array
    {
        $steps = $this->history($kinds);
        $placed = array_values(array_filter($steps, static fn (array $step): bool => 'place' === $step[0]));

        return [] === $placed ? $steps : [...array_values(array_filter($steps, static fn (array $step): bool => 'delete' !== $step[0])), ['delete', $placed[mt_rand(0, \count($placed) - 1)][1]]];
    }

    /**
     * @return array<mixed>
     */
    private function step(string $kind, int $number): array
    {
        $items = Shelf::items();
        $item = $items[mt_rand(0, 4)];
        $parcel = ['A', 'B'][mt_rand(0, 1)];
        $order = mt_rand(0, max(0, $number - 1));
        $event = [null, 'Lyon', 'Lille'][mt_rand(0, 2)];

        return match ($kind) {
            'restock' => ['restock', $item, mt_rand(1, 6), mt_rand(0, 1_000)],
            'receive parcel' => ['receive parcel', $parcel, [$item => mt_rand(0, 8), $items[mt_rand(0, 4)] => mt_rand(0, 8)], mt_rand(0, 1_000)],
            'correct parcel' => ['correct parcel', $parcel, $item, mt_rand(0, 8), mt_rand(0, 1_000)],
            'merge parcels' => ['merge parcels', $parcel, 'A' === $parcel ? 'B' : 'A'],
            'place' => ['place', $number, $event, $items[mt_rand(0, 3)], mt_rand(1, 5)],
            'use sleeves on' => ['use sleeves on', $order, mt_rand(1, 4)],
            'count' => ['count', $event ?? 'Lyon', $item, mt_rand(0, 8)],
            'class the gap' => ['class the gap', $event ?? 'Lyon', $item],
            'move' => ['move', 'shirt S', 'print'],
            default => [$kind, $order],
        };
    }

    /**
     * @param list<array<mixed>> $steps
     */
    private function unitsProblem(array $steps, bool $afterAMove): ?string
    {
        $shelf = $this->shelf();
        foreach ($steps as $step) {
            if (\in_array($step[0], ['delete', 'take the sleeves off'], true) && $shelf->wasCountedAfter($step[1])) {
                continue;
            }
            $shelf->apply($step);
            if ($shelf->parcelMergedAfterAMove !== $afterAMove) {
                if ($shelf->parcelMergedAfterAMove) {
                    return null;
                }
                continue;
            }
            $problem = $shelf->problem();
            if (null !== $problem) {
                return $problem;
            }
        }

        return null;
    }

    /**
     * @param list<array<mixed>> $steps
     */
    private function costProblem(array $steps): ?string
    {
        $shelf = $this->shelf();
        foreach ($steps as $step) {
            $shelf->apply($step);
            if ($shelf->wentNegative) {
                return null;
            }
            $problem = $shelf->costProblem();
            if (null !== $problem) {
                return $problem;
            }
        }

        return null;
    }

    /**
     * @param list<array<mixed>> $steps
     */
    private function deletionProblem(array $steps): ?string
    {
        $last = $steps[\count($steps) - 1] ?? null;
        if ('delete' !== ($last[0] ?? null)) {
            return null;
        }
        $number = $last[1];
        $with = $this->shelf();
        foreach ($steps as $step) {
            $with->apply($step);
        }
        $without = $this->shelf();
        foreach ($steps as $step) {
            if (!\in_array($step[0], ['place', 'delete', 'refund', 'use sleeves on', 'take the sleeves off'], true) || $number !== $step[1]) {
                $without->apply($step);
            }
        }
        $lots = !$with->wasCountedAfter($number) && [] === array_filter($steps, static fn (array $step): bool => \in_array($step[0], ['receive parcel', 'correct parcel', 'merge parcels', 'move'], true));

        return $with->contents($lots) == $without->contents($lots) ? null : 'stock '.json_encode($with->contents($lots)).', but '.json_encode($without->contents($lots)).' if the order had never been placed';
    }

    private function shelf(): Shelf
    {
        return new Shelf($this->createStub(...));
    }

    private function assertNoFailure(?string $failure): void
    {
        self::assertNull($failure, (string) $failure);
    }
}
