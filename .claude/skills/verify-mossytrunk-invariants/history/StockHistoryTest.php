<?php

declare(strict_types=1);

namespace MossytrunkInvariants\History;

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/Generated.php';
require_once __DIR__.'/Shelf.php';

final class StockHistoryTest extends TestCase
{
    private const array KINDS = ['place', 'place', 'place', 'place', 'count', 'count', 'use sleeves on', 'take the sleeves off', 'restock', 'receive parcel', 'correct parcel', 'merge parcels', 'refund', 'class the gap', 'move', 'merge orders', 'reprice'];

    public function testTheUnitsOnHandAreWhatCameInMinusWhatWentOut(): void
    {
        $this->assertNoFailure(Generated::firstFailure($this->history(...), $this->unitsProblem(...)));
    }

    public function testTheCostOfTheUnitsSoldAndLeftIsWhatWasPaid(): void
    {
        $this->assertNoFailure(Generated::firstFailure(fn (): array => $this->history(['restock', 'place', 'use sleeves on']), $this->costProblem(...)));
    }

    public function testDeletingAnOrderLeavesTheStockAsIfItHadNeverBeenPlaced(): void
    {
        $this->assertNoFailure(Generated::firstFailure($this->historyThatDeletes(...), $this->deletionProblem(...)));
    }

    public function testWorkingAnItemOutWithNothingDeletedGivesWhatWasRecorded(): void
    {
        $this->assertNoFailure(Generated::firstFailure(fn (): array => $this->historyBeforeASelection(self::KINDS), fn (array $steps): ?string => $this->played($steps)->workedOutProblem()));
    }

    public function testDeletingASelectionLeavesWhatDeletingItsOrdersOneByOneLeavesInAnyOrder(): void
    {
        $this->assertNoFailure(Generated::firstFailure(fn (): array => $this->historyThatDeletesASelection(self::KINDS), $this->selectionProblem(...)));
    }

    public function testDeletingASelectionWithNoClassedGapIsAsIfItsOrdersHadNeverBeenPlaced(): void
    {
        $this->assertNoFailure(Generated::firstFailure(fn (): array => $this->historyThatDeletesASelection(array_values(array_diff(self::KINDS, ['class the gap']))), $this->neverPlacedProblem(...)));
    }

    public function testAClassKeepsCoveringItsUnitsWhenTheGapShrinksThenGrows(): void
    {
        $steps = [
            ['restock', 'sticker', 10, 1_000],
            ['place', 0, 'Lyon', 'sticker', 3],
            ['count', 'Lyon', 'sticker', 7],
            ['refund', 0],
            ['place', 1, null, 'sticker', 2],
            ['count', 'Lyon', 'sticker', 6],
            ['class the gap', 'Lyon', 'sticker'],
        ];
        $shrunk = $this->played([...$steps, ['delete', 0]]);
        $grown = $this->played([...$steps, ['delete', 0], ['delete', 1]]);
        $neverPlaced = $this->played([['restock', 'sticker', 10, 1_000], ['count', 'Lyon', 'sticker', 7], ['count', 'Lyon', 'sticker', 6]]);

        self::assertSame([[10, 3], [5, 0]], array_map(static fn (array $line): array => [$line[2], $line[3]], $shrunk->inventories()));
        self::assertSame([[10, 3], [7, 0]], array_map(static fn (array $line): array => [$line[2], $line[3]], $grown->inventories()));
        self::assertSame([[10, 3], [7, 1]], array_map(static fn (array $line): array => [$line[2], $line[3]], $neverPlaced->inventories()));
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

    public function testDeletingARefundedOrderWhoseLinesAMoveJoinedErasesBothReturns(): void
    {
        $shelf = $this->played([
            ['restock', 'shirt M', 10, 1_000], ['restock', 'shirt S', 10, 1_000],
            ['place', 0, 'Lyon', 'shirt M', 2], ['place', 1, 'Lyon', 'shirt S', 3],
            ['merge orders', 0, 1], ['refund', 0],
            ['count', 'Lyon', 'shirt M', 8, 'shirt S', 10],
            ['move', 'shirt S', 'shirt M'],
            ['place', 2, 'Lyon', 'shirt M', 4], ['delete', 0],
        ]);

        self::assertSame(16, $shelf->contents(false)['shirt M'][0]);
        self::assertSame([[10, 0], [10, 0]], array_map(static fn (array $line): array => [$line[2], $line[3]], $shelf->inventories()));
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
            'count' => ['count', $event ?? 'Lyon', $item, mt_rand(0, 8), ...(0 === mt_rand(0, 2) ? [array_values(array_diff($items, [$item]))[mt_rand(0, 3)], mt_rand(0, 8)] : [])],
            'class the gap' => ['class the gap', $event ?? 'Lyon', $item],
            'move' => ['move', 'shirt S', 'print'],
            default => [$kind, $order],
        };
    }

    /**
     * @param list<array<mixed>> $steps
     */
    private function unitsProblem(array $steps): ?string
    {
        $shelf = $this->shelf();
        foreach ($steps as $step) {
            if (\in_array($step[0], ['delete', 'take the sleeves off'], true) && $shelf->wasCountedAfter($step[1])) {
                continue;
            }
            $shelf->apply($step);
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

    /**
     * @param list<string> $kinds
     *
     * @return list<array<mixed>>
     */
    private function historyBeforeASelection(array $kinds): array
    {
        $steps = [['restock', 'sticker', 10, 1_000], ['restock', 'shirt S', 10, 1_000], ['restock', 'sleeve', 10, 1_000]];
        for ($length = mt_rand(3, 12), $number = 3; $number < 3 + $length; ++$number) {
            $steps[] = $this->stepBeforeASelection($kinds[mt_rand(0, \count($kinds) - 1)], $number);
        }

        return $steps;
    }

    /**
     * @param list<string> $kinds
     *
     * @return list<array<mixed>>
     */
    private function historyThatDeletesASelection(array $kinds): array
    {
        $steps = $this->historyBeforeASelection($kinds);
        $placed = array_column(array_filter($steps, static fn (array $step): bool => 'place' === $step[0]), 1);
        shuffle($placed);

        return [...$steps, ['delete together', \array_slice($placed, 0, mt_rand(1, 3))]];
    }

    /**
     * @return array<mixed>
     */
    private function stepBeforeASelection(string $kind, int $number): array
    {
        $item = ['sticker', 'shirt S', 'print'][mt_rand(0, 2)];
        $event = 0 === mt_rand(0, 4) ? 'Lille' : 'Lyon';
        $order = mt_rand(3, $number);
        $parcel = ['A', 'B'][mt_rand(0, 1)];

        return match ($kind) {
            'place' => ['place', $number, 0 === mt_rand(0, 4) ? null : $event, $item, mt_rand(1, 3)],
            'count' => ['count', $event, 0 === mt_rand(0, 3) ? 'sleeve' : $item, mt_rand(2, 10)],
            'use sleeves on' => ['use sleeves on', $order, mt_rand(1, 3)],
            'restock' => ['restock', $item, mt_rand(1, 6), mt_rand(0, 1_000)],
            'receive parcel' => ['receive parcel', $parcel, [$item => mt_rand(0, 8)], mt_rand(0, 1_000)],
            'correct parcel' => ['correct parcel', $parcel, $item, mt_rand(0, 8), mt_rand(0, 1_000)],
            'merge parcels' => ['merge parcels', 'A', 'B'],
            'class the gap' => ['class the gap', $event, $item],
            'move' => ['move', 'shirt S', 'print'],
            'merge orders' => ['merge orders', $order, mt_rand(3, $number)],
            'reprice' => ['reprice', $item, mt_rand(1, 3) * 100],
            default => [$kind, $order],
        };
    }

    /**
     * @param list<array<mixed>> $steps
     */
    private function selectionProblem(array $steps): ?string
    {
        $selection = array_pop($steps);
        if ('delete together' !== ($selection[0] ?? null)) {
            return null;
        }
        $together = $this->left([...$steps, $selection]);
        $oldestFirst = $newestFirst = $shuffled = $selection[1];
        sort($oldestFirst);
        rsort($newestFirst);
        shuffle($shuffled);
        foreach ([$oldestFirst, $newestFirst, $shuffled] as $order) {
            $oneByOne = $this->left([...$steps, ...array_map(static fn (int $number): array => ['delete', $number], $order)]);
            if ($oneByOne != $together) {
                return 'deleted together '.json_encode($together).', one by one '.json_encode($order).' '.json_encode($oneByOne);
            }
        }

        return null;
    }

    /**
     * @param list<array<mixed>> $steps
     */
    private function neverPlacedProblem(array $steps): ?string
    {
        $selection = $steps[\count($steps) - 1] ?? null;
        if ('delete together' !== ($selection[0] ?? null)) {
            return null;
        }
        $gone = $selection[1];
        if (array_any($steps, static fn (array $step): bool => 'merge orders' === $step[0] && [] !== array_intersect([$step[1], $step[2]], $gone))) {
            return null;
        }
        $with = $this->played($steps);
        $without = $this->played(array_values(array_filter($steps, static fn (array $step): bool => !\in_array($step[0], ['place', 'refund', 'use sleeves on', 'take the sleeves off'], true) || !\in_array($step[1], $gone, true))));
        foreach ($with->contents(true) as $name => [$onHand, $lots]) {
            [$expectedOnHand, $expectedLots] = $without->contents(true)[$name];
            if ($onHand !== $expectedOnHand || (!$without->wasMovedOrParcelled($name) && $lots !== $expectedLots)) {
                return "{$name}: ".json_encode([$onHand, $lots]).', but '.json_encode([$expectedOnHand, $expectedLots]).' if the orders had never been placed';
            }
        }

        return $with->inventories() == $without->inventories() ? null : 'inventories '.json_encode($with->inventories()).', but '.json_encode($without->inventories()).' if the orders had never been placed';
    }

    /**
     * @param list<array<mixed>> $steps
     *
     * @return array<mixed>
     */
    private function left(array $steps): array
    {
        $shelf = $this->played($steps);

        return [$shelf->contents(true), $shelf->inventories()];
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
