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
use App\Stock\Domain\StockCount;
use App\Stock\Domain\StockItem;
use App\Tests\Support\Costs;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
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
        $this->sticker = Costs::bought(Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestCategory::get(), TestMoment::get()), 100);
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

    public function testAWorkedOutLineKeepsItsClassAndPricesOnlyWhatIsStillUnexplained(): void
    {
        $check = $this->check(7);
        $key = new ItemKey($this->sticker->id(), null);
        $line = $check->lines()[0];
        self::assertFalse($line->isDismissed());
        $check->dismiss($line->id());
        self::assertTrue($line->isDismissed());

        $line->record(12, 2);

        self::assertSame([12, 5, 3, 2], [$line->expected(), $line->missing(), $line->dismissedUnits(), $check->unexplainedUnits()]);
        self::assertSame(2, $check->explain($key, 3)->quantity);
    }

    public function testAClassCoversNothingOnceNothingIsMissing(): void
    {
        $check = $this->check(7);
        $line = $check->lines()[0];
        $check->dismiss($line->id());

        $line->record(7, 0);

        self::assertFalse($line->isDismissed());
        self::assertSame([0, 0], [$check->explain(new ItemKey($this->sticker->id(), null), 2)->quantity, $check->explain(new ItemKey($this->sticker->id(), null), 2)->cost->amount()]);
    }

    public function testAGapSmallerThanItsClassPricesNothingAsAlreadyExplained(): void
    {
        $check = $this->check(4);
        $line = $check->lines()[0];
        $check->dismiss($line->id());

        $line->record(6, 2);

        self::assertSame(2, $line->missing());
        self::assertSame(600, $check->explain(new ItemKey($this->sticker->id(), null), 2)->cost->amount());
    }

    public function testAMatchingCountHasNothingToDismiss(): void
    {
        $check = $this->check(10);

        $this->expectException(NothingToResolve::class);

        $check->dismiss($check->lines()[0]->id());
    }

    public function testMissingSuppliesAreConsumedNotFlagged(): void
    {
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestCategory::get(), TestMoment::get());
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
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestCategory::get(), TestMoment::get());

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
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestCategory::get(), TestMoment::get());
        $formerly = new ItemKey($this->sticker->id(), null);
        $now = new ItemKey($flyer->id(), null);
        $before = new Ulid();
        $moment = new Ulid();
        $after = new Ulid();

        $check->move($formerly, $flyer->sellable(null), true, $moment);
        $line = $check->lines()[0];

        self::assertTrue($line->covers($before, $formerly));
        self::assertFalse($line->covers($before, $now));
        self::assertTrue($line->covers($after, $now));
        self::assertFalse($line->covers($after, $formerly));
        self::assertTrue($line->covers($before, null));
        self::assertTrue($line->explains($this->eventId, $before, $formerly));
        self::assertFalse($line->explains($this->eventId, $before, $now));
        self::assertFalse($line->explains(new Ulid(), $before, $formerly));
    }

    public function testAnItemOfAnotherKeyIsNotMoved(): void
    {
        $check = $this->check(7);
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestCategory::get(), TestMoment::get());

        $check->move(new ItemKey($this->sticker->id(), 'Rose'), $flyer->sellable(null), true, new Ulid());

        self::assertSame($this->sticker->id()->toRfc4122(), $check->lines()[0]->productId()->toRfc4122());
    }

    public function testAMoveOntoACountedItemKeepsBothLines(): void
    {
        $hoodie = Costs::bought(Product::create(TestWorkspace::get(), 'HOO', 'Hoodie', Money::cents(4_000), TestCategory::get(), TestMoment::get()), 100);
        $hoodieStock = StockItem::open($hoodie, null);
        $hoodieStock->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $check = StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [
            new StockCount($this->stock, 7, $this->sticker->buyingPrice()),
            new StockCount($hoodieStock, 8, $hoodie->buyingPrice()),
        ]);

        $check->move(new ItemKey($this->sticker->id(), null), $hoodie->sellable(null), false, new Ulid());

        self::assertSame(4, $check->explain(new ItemKey($hoodie->id(), null), 4)->quantity);
        self::assertSame(1, $check->unexplainedUnits());
    }

    public function testADismissedLineIsMovedToo(): void
    {
        $check = $this->check(7);
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestCategory::get(), TestMoment::get());
        $check->dismiss($check->lines()[0]->id());

        $check->move(new ItemKey($this->sticker->id(), null), $flyer->sellable(null), true, new Ulid());

        self::assertSame([$flyer->id()->toRfc4122(), true], [$check->lines()[0]->productId()->toRfc4122(), $check->lines()[0]->isDismissed()]);
    }

    public function testALineFollowsAMoveWhateverTheCaseOfTheVariant(): void
    {
        $this->sticker->addVariant($this->sticker->category()->offerVariant('Rose'));
        $stock = StockItem::open($this->sticker, 'Rose');
        $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $check = StockCheck::take(TestWorkspace::get(), $this->eventId, new \DateTimeImmutable('2026-07-13'), [new StockCount($stock, 7, $this->sticker->buyingPrice())]);
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestCategory::get(), TestMoment::get());

        $check->move(new ItemKey($this->sticker->id(), 'rose'), $flyer->sellable(null), true, new Ulid());

        self::assertTrue($check->lines()[0]->isFor(new ItemKey($flyer->id(), null)));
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
}
