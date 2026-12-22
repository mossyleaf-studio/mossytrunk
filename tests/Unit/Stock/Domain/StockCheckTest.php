<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Product\Domain\Product;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Stock\Domain\Exception\CountedTwice;
use App\Stock\Domain\Exception\EmptyStockCheck;
use App\Stock\Domain\Exception\NothingToResolve;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckLine;
use App\Stock\Domain\StockCount;
use App\Stock\Domain\StockItem;
use App\Tests\Support\Costs;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class StockCheckTest extends TestCase
{
    private Ulid $eventId;
    private Product $sticker;
    private StockItem $stock;

    protected function setUp(): void
    {
        $this->eventId = new Ulid();
        $this->sticker = Costs::bought(Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get()), 100);
        $this->stock = StockItem::open($this->sticker, null);
        $this->stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
    }

    public function testMissingUnitsAreUnexplainedUntilAnOrderExplainsThem(): void
    {
        $check = $this->check(7);

        self::assertSame(3, $check->unexplainedUnits());
        self::assertSame(7, $this->stock->onHand());

        $explained = $check->explain(new ItemKey($this->sticker->id(), null), 2);

        self::assertSame(2, $explained->quantity);
        self::assertSame(200, $explained->cost->amount());
        self::assertSame(1, $check->unexplainedUnits());
    }

    public function testNothingOrANegativeNumberOfUnitsExplainsNothing(): void
    {
        $check = $this->check(7);
        $key = new ItemKey($this->sticker->id(), null);

        self::assertSame([0, 0], [$check->explain($key, 0)->quantity, $check->explain($key, -2)->quantity]);
        self::assertSame(3, $check->unexplainedUnits());
    }

    public function testAnOrderCannotExplainMoreThanWhatIsMissing(): void
    {
        $check = $this->check(9);

        self::assertSame(1, $check->explain(new ItemKey($this->sticker->id(), null), 4)->quantity);
        self::assertSame(0, $check->unexplainedUnits());
    }

    public function testReleasingTheUnitsOfADeletedOrderFlagsThemAgain(): void
    {
        $check = $this->check(7);
        $key = new ItemKey($this->sticker->id(), null);
        $check->explain($key, 3);

        self::assertSame(2, $check->release($key, new Ulid(), null, static fn (): int => 1, 2));
        self::assertSame(2, $check->unexplainedUnits());
    }

    public function testReleasingKeepsTheUnitsOthersExplained(): void
    {
        $check = $this->check(7);
        $key = new ItemKey($this->sticker->id(), null);
        $check->explain($key, 2);

        self::assertSame(0, $check->release($key, new Ulid(), null, static fn (): int => 5, 2));
        self::assertSame(1, $check->unexplainedUnits());
    }

    public function testAClassedGapGivesBackTheUnitsItsOrdersExplainedAndKeepsWhatTheClassCovers(): void
    {
        $check = $this->check(7);
        $key = new ItemKey($this->sticker->id(), null);
        $check->explain($key, 1);
        $check->dismiss($check->lines()[0]->id());

        self::assertSame(1, $check->release($key, new Ulid(), null, static fn (): int => 0, 3));
        self::assertSame(1, $check->unexplainedUnits());
        self::assertSame(0, $check->release($key, new Ulid(), null, static fn (): int => 0, 3));
    }

    public function testAGapClassedAgainCoversWhatWasClassedBefore(): void
    {
        $check = $this->check(7);
        $key = new ItemKey($this->sticker->id(), null);
        $line = $check->lines()[0];
        self::assertFalse($line->isDismissed());
        $check->explain($key, 1);
        $check->dismiss($line->id());
        self::assertTrue($line->isDismissed());
        $check->release($key, new Ulid(), null, static fn (): int => 0, 1);
        $check->dismiss($line->id());

        self::assertSame(0, $check->release($key, new Ulid(), null, static fn (): int => 0, 3));
        self::assertSame(0, $check->unexplainedUnits());
    }

    public function testWideningAGapMakesLaterOrdersExplainItAgain(): void
    {
        $check = $this->check(8);
        $key = new ItemKey($this->sticker->id(), null);

        self::assertSame(1, $check->lines()[0]->widen(2, 1));
        self::assertSame(3, $check->unexplainedUnits());
        self::assertSame(0, $check->lines()[0]->widen(0, 1));
    }

    public function testWideningAGapExplainsNothingWhenLaterOrdersAreAllExplained(): void
    {
        $check = $this->check(7);
        $key = new ItemKey($this->sticker->id(), null);
        $check->explain($key, 3);

        self::assertSame(0, $check->lines()[0]->widen(1, 0));
        self::assertSame(1, $check->unexplainedUnits());
    }

    public function testNarrowingAGapShrinksTheUnexplainedUnitsFirst(): void
    {
        $check = $this->check(6);
        $key = new ItemKey($this->sticker->id(), null);
        $check->explain($key, 1);

        $narrowing = $check->lines()[0]->narrow(2);

        self::assertSame([1, 0], [$narrowing->stillExplained, $narrowing->released]);
        self::assertSame(1, $check->unexplainedUnits());
    }

    public function testNarrowingAGapReleasesTheUnitsLaterOrdersExplainedOnceNothingIsLeftUnexplained(): void
    {
        $check = $this->check(6);
        $key = new ItemKey($this->sticker->id(), null);
        $check->explain($key, 3);

        $narrowing = $check->lines()[0]->narrow(3);

        self::assertSame([1, 2], [$narrowing->stillExplained, $narrowing->released]);
        self::assertSame(0, $check->unexplainedUnits());
    }

    public function testNarrowingAClassedGapLowersTheUnitsTheClassCovers(): void
    {
        $check = $this->check(6);
        $key = new ItemKey($this->sticker->id(), null);
        $check->dismiss($check->lines()[0]->id());

        $narrowing = $check->lines()[0]->narrow(3);

        self::assertSame([0, 0], [$narrowing->stillExplained, $narrowing->released]);
        self::assertSame(1, $check->lines()[0]->missing());
        self::assertSame(0, $check->lines()[0]->explainable());
    }

    public function testNarrowingAClassedGapTakesFromTheUnexplainedThenExplainedThenCoveredUnits(): void
    {
        $check = $this->check(4);
        $key = new ItemKey($this->sticker->id(), null);
        $check->explain($key, 3);
        $check->dismiss($check->lines()[0]->id());
        $check->lines()[0]->widen(2, 0);

        $narrowing = $check->lines()[0]->narrow(6);

        self::assertSame([0, 3], [$narrowing->stillExplained, $narrowing->released]);
        self::assertSame([2, 0, 0], [$check->lines()[0]->missing(), $check->lines()[0]->explainable(), $check->unexplainedUnits()]);
    }

    public function testNarrowingASurplusOrAnUnknownItemChangesNothing(): void
    {
        $check = $this->check(12);
        $key = new ItemKey($this->sticker->id(), null);

        self::assertSame([0, 0], [$check->lines()[0]->narrow(1)->stillExplained, $check->lines()[0]->narrow(1)->released]);
        self::assertNull($check->lineCounting(new ItemKey($this->sticker->id(), 'unknown'), new Ulid(), null));
        self::assertSame(0, $check->unexplainedUnits());
    }

    public function testAWideningNeverMakesAGapOfASurplus(): void
    {
        $check = $this->check(12);
        $key = new ItemKey($this->sticker->id(), null);

        self::assertSame(0, $check->lines()[0]->widen(1, 0));
        self::assertSame(0, $check->unexplainedUnits());
    }

    public function testSurplusIsNotAMissingOrder(): void
    {
        $check = $this->check(12);

        self::assertSame(0, $check->unexplainedUnits());
        self::assertSame(2, $check->lines()[0]->surplus());
    }

    public function testDismissedDiscrepancyIsNoLongerUnexplained(): void
    {
        $check = $this->check(8);

        $check->dismiss($check->lines()[0]->id());

        self::assertSame(0, $check->unexplainedUnits());
        self::assertTrue($check->lines()[0]->isDismissed());
    }

    public function testAMatchingCountHasNothingToDismiss(): void
    {
        $check = $this->check(10);

        $this->expectException(NothingToResolve::class);

        $check->dismiss($check->lines()[0]->id());
    }

    public function testMissingSuppliesAreConsumedNotFlagged(): void
    {
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestProductType::get(), TestMoment::get());
        $flyers = StockItem::open($flyer, null);
        $flyers->receive(100, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));

        $check = StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [new StockCount($flyers, 60, Money::zero()), new StockCount($this->stock, 9, $this->sticker->buyingPrice())]);

        self::assertSame(1, $check->unexplainedUnits());
        self::assertSame([40, 400], [$check->lines()[0]->consumed(), $check->consumedSupplies()->amount()]);

        $check->explain(new ItemKey($flyer->id(), null), 10);
        self::assertSame([30, 300], [$check->lines()[0]->consumed(), $check->consumedSupplies()->amount()]);

        $this->expectException(NothingToResolve::class);
        $check->dismiss($check->lines()[0]->id());
    }

    public function testAnItemCannotBeCountedTwice(): void
    {
        $this->expectException(CountedTwice::class);

        StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [
            new StockCount($this->stock, 7, Money::zero()),
            new StockCount($this->stock, 6, Money::zero()),
        ]);
    }

    public function testACheckCountsAtLeastOneItem(): void
    {
        $this->expectException(EmptyStockCheck::class);

        StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), []);
    }

    public function testAMovedItemKeepsItsGapUnderTheTargetAndExplainsItsOrders(): void
    {
        $check = $this->check(7);
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestProductType::get(), TestMoment::get());

        $check->move(new ItemKey($this->sticker->id(), null), $flyer->sellable(null), true, new Ulid());
        $line = $check->lines()[0];

        self::assertSame([$flyer->id()->toRfc4122(), 'Flyer', true], [$line->productId()->toRfc4122(), $line->label(), $line->isSupply()]);
        self::assertSame(0, $check->explain(new ItemKey($this->sticker->id(), null), 3)->quantity);
        self::assertSame(3, $check->explain(new ItemKey($flyer->id(), null), 3)->quantity);
        self::assertSame(0, $check->unexplainedUnits());
    }

    public function testAMovedLineCoversTheUnitsTakenFromItsFormerItemBeforeTheMoveAndFromTheTargetAfterIt(): void
    {
        $check = $this->check(7);
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestProductType::get(), TestMoment::get());
        $formerly = new ItemKey($this->sticker->id(), null);
        $now = new ItemKey($flyer->id(), null);
        $before = new Ulid();
        $moment = new Ulid();
        $after = new Ulid();

        $check->move($formerly, $flyer->sellable(null), true, $moment);

        self::assertTrue($check->covers($now, $before, $formerly));
        self::assertFalse($check->covers($now, $before, $now));
        self::assertTrue($check->covers($now, $after, $now));
        self::assertFalse($check->covers($now, $after, $formerly));
        self::assertTrue($check->covers($now, $before, null));
        self::assertFalse($check->covers($formerly, $before, $formerly));
        self::assertFalse($check->covers(new ItemKey(new Ulid(), null), $before, null));
    }

    public function testATakingIsReleasedOnlyFromTheLinesThatCountedItsItem(): void
    {
        $before = new Ulid();
        [$check, $key] = $this->twoLinesOnHoodie(7, 7);
        $check->explain($key, 6);

        self::assertSame(3, $check->release($key, $before, new ItemKey($this->sticker->id(), null), static fn (): int => 0, 10));
        self::assertSame(3, $check->unexplainedUnits());
    }

    public function testTheUnitsOthersExplainedAreJudgedLineByLine(): void
    {
        $before = new Ulid();
        [$check, $key] = $this->twoLinesOnHoodie(7, 7);
        $check->explain($key, 6);
        $first = $check->lines()[0];

        self::assertSame(2, $check->release($key, $before, new ItemKey($this->sticker->id(), null), static fn (StockCheckLine $line): int => $line === $first ? 1 : 3, 10));
    }

    public function testTheUnitsOthersExplainedAreSpentAcrossEveryLineBeforeTheNext(): void
    {
        [$check, $key] = $this->threeLinesOnHoodie();
        $lines = $check->lines();
        $check->explain($key, 9);

        $released = $check->release($key, new Ulid(), null, static fn (StockCheckLine $line): int => [3, 3, 1][array_search($line, $lines, true)], 100);

        self::assertSame(6, $released);
    }

    public function testTheLineCountingAnItemIsTheOneThatCountedItAtThatMoment(): void
    {
        $before = new Ulid();
        [$check, $key] = $this->twoLinesOnHoodie(7, 7);
        $sticker = new ItemKey($this->sticker->id(), null);

        self::assertSame($check->lines()[0], $check->lineCounting($key, $before, $sticker));
        self::assertSame($check->lines()[1], $check->lineCounting($key, $before, $key));
        self::assertSame($check->lines()[0], $check->lineCounting($key, new Ulid(), null));
        self::assertNull($check->lineCounting($key, $before, new ItemKey(new Ulid(), null)));
    }

    public function testAnItemOfAnotherKeyIsNotMoved(): void
    {
        $check = $this->check(7);
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestProductType::get(), TestMoment::get());

        $check->move(new ItemKey($this->sticker->id(), 'Rose'), $flyer->sellable(null), true, new Ulid());

        self::assertSame($this->sticker->id()->toRfc4122(), $check->lines()[0]->productId()->toRfc4122());
    }

    public function testAMoveOntoACountedItemKeepsBothLinesAndEveryOneIsReleased(): void
    {
        $hoodie = Costs::bought(Product::create(TestWorkspace::get(), 'HOO', 'Hoodie', Money::cents(4_000), TestProductType::get(), TestMoment::get()), 100);
        $hoodieStock = StockItem::open($hoodie, null);
        $hoodieStock->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $check = StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [
            new StockCount($this->stock, 7, $this->sticker->buyingPrice()),
            new StockCount($hoodieStock, 8, $hoodie->buyingPrice()),
        ]);
        $key = new ItemKey($hoodie->id(), null);

        $check->move(new ItemKey($this->sticker->id(), null), $hoodie->sellable(null), false, new Ulid());

        self::assertSame(4, $check->explain($key, 4)->quantity);
        self::assertSame(1, $check->unexplainedUnits());
        self::assertSame(4, $check->release($key, new Ulid(), null, static fn (): int => 0, 4));
        self::assertSame(5, $check->unexplainedUnits());
    }

    public function testReleasingSkipsTheUnitsOthersExplainedOnTheFirstLine(): void
    {
        $hoodie = Costs::bought(Product::create(TestWorkspace::get(), 'HOO', 'Hoodie', Money::cents(4_000), TestProductType::get(), TestMoment::get()), 100);
        $hoodieStock = StockItem::open($hoodie, null);
        $hoodieStock->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $check = StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [
            new StockCount($this->stock, 7, $this->sticker->buyingPrice()),
            new StockCount($hoodieStock, 8, $hoodie->buyingPrice()),
        ]);
        $key = new ItemKey($hoodie->id(), null);
        $check->move(new ItemKey($this->sticker->id(), null), $hoodie->sellable(null), false, new Ulid());
        $check->explain($key, 5);

        self::assertSame(2, $check->release($key, new Ulid(), null, static fn (): int => 3, 2));
    }

    public function testADismissedLineIsMovedToo(): void
    {
        $check = $this->check(7);
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestProductType::get(), TestMoment::get());
        $check->dismiss($check->lines()[0]->id());

        $check->move(new ItemKey($this->sticker->id(), null), $flyer->sellable(null), true, new Ulid());

        self::assertSame([$flyer->id()->toRfc4122(), true], [$check->lines()[0]->productId()->toRfc4122(), $check->lines()[0]->isDismissed()]);
    }

    public function testALineFollowsAMoveWhateverTheCaseOfTheVariant(): void
    {
        $this->sticker->addVariant($this->sticker->type()->offerVariant('Rose'));
        $stock = StockItem::open($this->sticker, 'Rose');
        $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $check = StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [new StockCount($stock, 7, $this->sticker->buyingPrice())]);
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestProductType::get(), TestMoment::get());

        $check->move(new ItemKey($this->sticker->id(), 'rose'), $flyer->sellable(null), true, new Ulid());

        self::assertTrue($check->lines()[0]->isFor(new ItemKey($flyer->id(), null)));
    }

    public function testEveryLineOfAKeyIsReleasedWithinTheLimitLeftByTheOnesBeforeIt(): void
    {
        [$check, $key] = $this->twoLinesOnHoodie(7, 7);
        $check->explain($key, 6);

        self::assertSame(4, $check->release($key, new Ulid(), null, static fn (): int => 0, 4));
        self::assertSame(4, $check->unexplainedUnits());
    }

    public function testTheUnitsOthersExplainedAreNotNegativeAfterALine(): void
    {
        [$check, $key] = $this->twoLinesOnHoodie(7, 7);
        $check->explain($key, 6);

        self::assertSame(6, $check->release($key, new Ulid(), null, static fn (): int => 0, 10));
    }

    public function testADismissedLineLeavesTheUnitsOthersExplainedToTheNextLine(): void
    {
        [$check, $key] = $this->twoLinesOnHoodie(7, 7);
        $check->dismiss($check->lines()[0]->id());
        $check->explain($key, 3);

        self::assertSame(1, $check->release($key, new Ulid(), null, static fn (): int => 2, 10));
    }

    public function testPartialExplanationsPriceTheMissingUnitsOneAfterTheOther(): void
    {
        $stock = StockItem::open($this->sticker, null);
        $stock->receive(3, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $check = StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [new StockCount($stock, 0, Money::zero())]);
        $key = new ItemKey($this->sticker->id(), null);

        self::assertSame(
            [333, 334, 333],
            [$check->explain($key, 1)->cost->amount(), $check->explain($key, 1)->cost->amount(), $check->explain($key, 1)->cost->amount()],
        );
    }

    public function testALineMovedOntoAnUnknownProductStaysWhereItIs(): void
    {
        $check = $this->check(7);

        $check->move(new ItemKey($this->sticker->id(), null), SellableItem::unknown('Mystery', Money::zero()), false, new Ulid());

        self::assertTrue($check->lines()[0]->isFor(new ItemKey($this->sticker->id(), null)));
    }

    public function testAMatchingCountHasNeitherMissingNorSurplusUnitsAndPricesNothing(): void
    {
        $check = $this->check(10);
        $line = $check->lines()[0];

        self::assertSame([0, 0, 0], [$line->missing(), $line->surplus(), $check->explain(new ItemKey($this->sticker->id(), null), 2)->quantity]);
        self::assertSame(0, $check->explain(new ItemKey($this->sticker->id(), null), 2)->cost->amount());
    }

    public function testMissingAndSurplusUnitsAreNeverNegative(): void
    {
        $short = $this->check(7)->lines()[0];
        $over = $this->check(12)->lines()[0];

        self::assertSame([3, 0], [$short->missing(), $short->surplus()]);
        self::assertSame([0, 5], [$over->missing(), $over->surplus()]);
    }

    private function check(int $counted): StockCheck
    {
        return StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [new StockCount($this->stock, $counted, $this->sticker->buyingPrice())]);
    }

    /**
     * @return array{StockCheck, ItemKey}
     */
    private function threeLinesOnHoodie(): array
    {
        $hoodie = Costs::bought(Product::create(TestWorkspace::get(), 'HOO', 'Hoodie', Money::cents(4_000), TestProductType::get(), TestMoment::get()), 100);
        $mug = Costs::bought(Product::create(TestWorkspace::get(), 'MUG', 'Mug', Money::cents(900), TestProductType::get(), TestMoment::get()), 100);
        $stocks = array_map(static function (Product $product): StockItem {
            $stock = StockItem::open($product, null);
            $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));

            return $stock;
        }, [$hoodie, $mug]);
        $check = StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [
            new StockCount($this->stock, 7, $this->sticker->buyingPrice()),
            new StockCount($stocks[1], 7, $mug->buyingPrice()),
            new StockCount($stocks[0], 7, $hoodie->buyingPrice()),
        ]);
        $check->move(new ItemKey($this->sticker->id(), null), $hoodie->sellable(null), false, new Ulid());
        $check->move(new ItemKey($mug->id(), null), $hoodie->sellable(null), false, new Ulid());

        return [$check, new ItemKey($hoodie->id(), null)];
    }

    /**
     * @return array{StockCheck, ItemKey}
     */
    private function twoLinesOnHoodie(int $stickerCounted, int $hoodieCounted): array
    {
        $hoodie = Costs::bought(Product::create(TestWorkspace::get(), 'HOO', 'Hoodie', Money::cents(4_000), TestProductType::get(), TestMoment::get()), 100);
        $hoodieStock = StockItem::open($hoodie, null);
        $hoodieStock->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $check = StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [
            new StockCount($this->stock, $stickerCounted, $this->sticker->buyingPrice()),
            new StockCount($hoodieStock, $hoodieCounted, $hoodie->buyingPrice()),
        ]);
        $check->move(new ItemKey($this->sticker->id(), null), $hoodie->sellable(null), false, new Ulid());

        return [$check, new ItemKey($hoodie->id(), null)];
    }
}
