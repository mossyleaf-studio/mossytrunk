<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Product\Domain\Product;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Stock\Domain\ItemHistory;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\Movement;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckLine;
use App\Stock\Domain\StockCount;
use App\Stock\Domain\StockItem;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class ItemHistoryTest extends TestCase
{
    private Ulid $eventId;
    private Product $sticker;
    private StockItem $stock;

    protected function setUp(): void
    {
        $this->eventId = new Ulid();
        $this->sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestCategory::get(), TestMoment::get());
        $this->stock = $this->stocked($this->sticker);
    }

    public function testTheOrdersThatExplainedAGapLeaveItAllMissingAgain(): void
    {
        $line = $this->countAt(8);
        $taken = [$this->taking(1), $this->taking(1)];

        self::assertSame([8, [[10, 2]]], $this->without([$line], 8, [], $taken));
    }

    public function testAKeptOrderExplainsTheGapADeletedOneLeaves(): void
    {
        $line = $this->countAt(8);
        [$deleted, $kept] = [$this->taking(2), $this->taking(1)];

        self::assertSame([7, [[10, 0]]], $this->without([$line], 7, [$deleted, $kept], []));
        self::assertSame([8, [[10, 1]]], $this->without([$line], 7, [$kept], [$deleted]));
    }

    public function testUnitsTakenBeforeAnInventoryStayCountedAndWidenItsGap(): void
    {
        $deleted = $this->taking(2);
        $line = $this->countAt(8);

        self::assertSame([8, [[12, 4]]], $this->without([$line], 8, [], [$deleted]));
    }

    public function testUnitsTakenSinceTheLastInventoryGoBackToStock(): void
    {
        $line = $this->countAt(8);
        $deleted = $this->taking(3, eventId: null);

        self::assertSame([8, [[10, 2]]], $this->without([$line], 5, [], [$deleted]));
    }

    public function testOnlyAnOrderOfTheEventOfAnInventoryExplainsItsGap(): void
    {
        $line = $this->countAt(8);
        [$elsewhere, $online] = [$this->taking(1, eventId: new Ulid()), $this->taking(1, eventId: null)];
        $deleted = $this->taking(1, eventId: null);

        self::assertSame([6, [[10, 2]]], $this->without([$line], 5, [$elsewhere, $online], [$deleted]));
    }

    public function testAClassKeepsCoveringTheUnitsItCovered(): void
    {
        $deleted = $this->taking(1);
        $line = $this->countAt(8);
        $line->dismiss();

        self::assertSame([8, [[11, 1]]], $this->without([$line], 8, [], [$deleted]));
    }

    public function testAGapSmallerThanWhatWasClassedLeavesNothingUnexplained(): void
    {
        $returned = $this->taking(-2, eventId: null);
        $line = $this->countAt(8);
        $line->dismiss();

        self::assertSame([8, [[8, 0]]], $this->without([$line], 8, [], [$returned]));
    }

    public function testTheNewestInventoryOfAnEventIsExplainedFirst(): void
    {
        $older = $this->countAt(8);
        $newer = $this->countAt(7);
        [$kept, $deleted] = [$this->taking(1), $this->taking(1, eventId: null)];

        self::assertSame([7, [[10, 2], [8, 0]]], $this->without([$older, $newer], 6, [$kept], [$deleted]));
    }

    public function testAnOrderWidensOnlyTheFirstInventoryThatCountedIt(): void
    {
        $deleted = $this->taking(2);
        $older = $this->countAt(8);
        $newer = $this->countAt(8);

        self::assertSame([8, [[12, 4], [8, 0]]], $this->without([$newer, $older], 8, [], [$deleted]));
    }

    public function testMovementsAreReadFromTheOldestWhateverTheOrderTheyComeIn(): void
    {
        $early = $this->taking(3);
        $line = $this->countAt(8);
        $late = $this->taking(1);
        $deleted = $this->taking(1, eventId: null);

        self::assertSame([8, [[10, 1]]], $this->without([$line], 7, [$late, $early], [$deleted]));
    }

    public function testUnitsCountedFromALaterMomentAreNotCountedByTheInventoriesBefore(): void
    {
        $moment = new Ulid();
        $line = $this->countAt(8);
        $restamped = new Movement($moment, new Ulid(), 2);

        self::assertSame([8, [[10, 2]]], $this->without([$line], 6, [], [$restamped]));
    }

    public function testAnInventoryNeitherCountsNorExplainsTheUnitsTakenAtItsOwnMoment(): void
    {
        $line = $this->countAt(8);
        $together = new Movement($line->checkId(), $line->checkId(), 1, null, $this->eventId);

        self::assertSame([8, [[10, 2]]], $this->without([$line], 7, [], [$together]));
    }

    public function testTheFirstInventoryThatCountedTheItemTheUnitsCameFromIsTheOneAdjusted(): void
    {
        $formerly = new ItemKey($this->sticker->id(), null);
        $print = Product::create(TestWorkspace::get(), 'PRT', 'Print', Money::cents(400), TestCategory::get(), TestMoment::get());
        $prints = $this->stocked($print);
        $deleted = $this->taking(1, item: $formerly);
        $printCount = $this->countAt(8, $prints);
        $stickerCount = $this->countAt(8);
        $stickerCount->moveTo(new ItemKey($print->id(), null), $print->sellable(null), false, new Ulid());

        self::assertSame([16, [[10, 2], [11, 3]]], $this->without([$printCount, $stickerCount], 16, [], [$deleted]));
        self::assertSame([16, [[11, 3], [10, 2]]], $this->without([$printCount, $stickerCount], 16, [], [$this->taking(1, item: new ItemKey(new Ulid(), null), at: $deleted->moment)]));
    }

    public function testWhatCameInIsWhatEachInventoryExpectedPlusWhatLeftSinceTheOneBefore(): void
    {
        $sold = $this->taking(2, eventId: null);
        $older = $this->countAt(8);
        $explaining = $this->taking(1);
        $newer = $this->countAt(7);
        $since = $this->taking(3, eventId: null);
        $history = new ItemHistory([$older, $newer], 4);

        self::assertSame([12, 8, 7], $history->cameIn([$since, $explaining, $sold]));
    }

    /**
     * @param list<StockCheckLine> $lines
     * @param list<Movement>       $kept
     * @param list<Movement>       $removed
     *
     * @return array{int, list<array{int, int}>}
     */
    private function without(array $lines, int $onHand, array $kept, array $removed): array
    {
        $worked = new ItemHistory($lines, $onHand)->without($kept, $removed);
        usort($worked['lines'], static fn (array $a, array $b): int => $a[0]->checkId()->compare($b[0]->checkId()));

        return [$worked['onHand'], array_map(static fn (array $line): array => [$line[1], $line[2]], $worked['lines'])];
    }

    private function stocked(Product $product): StockItem
    {
        $stock = StockItem::open($product, null);
        $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));

        return $stock;
    }

    private function countAt(int $counted, ?StockItem $stock = null): StockCheckLine
    {
        return StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [new StockCount($stock ?? $this->stock, $counted, Money::zero())])->lines()[0];
    }

    private function taking(int $units, Ulid|false|null $eventId = false, ?ItemKey $item = null, ?Ulid $at = null): Movement
    {
        $at ??= new Ulid();

        return new Movement($at, $at, $units, $item, false === $eventId ? $this->eventId : $eventId);
    }
}
