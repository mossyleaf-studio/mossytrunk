<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Product\Domain\Exception\VariantRequired;
use App\Product\Domain\Product;
use App\Shared\Domain\Money;
use App\Stock\Domain\Exception\NegativeCount;
use App\Stock\Domain\Exception\NonPositiveStockQuantity;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\ReturnedUnits;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;
use App\Tests\Support\Costs;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class StockItemTest extends TestCase
{
    private Product $sticker;

    protected function setUp(): void
    {
        $this->sticker = Costs::bought(Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get()), 90);
    }

    public function testASupplierOrderLotIsRestatedKeepingWhatWasSold(): void
    {
        $order = new Ulid();
        $stock = $this->stock();
        $stock->restate($order, 100, Money::cents(1_000), self::at('2026-01-01'));
        $stock->withdraw(30, Money::cents(90));

        $lot = $stock->restate($order, 50, Money::cents(1_000), self::at('2026-01-01'));

        self::assertSame([20, 20, 400], [$stock->onHand(), $lot?->remaining(), $stock->remainingValue()->amount()]);
        self::assertNull($stock->restate($order, 0, Money::zero(), self::at('2026-01-01')));
        self::assertSame([-30, []], [$stock->onHand(), $stock->lots()]);
    }

    public function testOldestLotIsSoldFirst(): void
    {
        $stock = $this->stock();
        $stock->receive(10, Money::cents(500), LotOrigin::Purchase, self::at('2026-01-01'));
        $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-02-01'));

        self::assertSame(500 + 200, $stock->withdraw(12, Money::cents(90))->amount());
        self::assertSame(8, $stock->onHand());
        self::assertSame(800, $stock->remainingValue()->amount());
    }

    public function testLotReceivedWithAnOlderDateIsSoldBeforeNewerOnes(): void
    {
        $stock = $this->stock();
        $stock->receive(5, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-02-01'));
        $stock->receive(5, Money::cents(500), LotOrigin::Purchase, self::at('2026-01-01'));

        self::assertSame(500, $stock->withdraw(5, Money::cents(90))->amount());
    }

    public function testUnitCostsOfALotAlwaysAddUpToWhatWasPaid(): void
    {
        $stock = $this->stock();
        $stock->receive(3, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-01-01'));

        $costs = [$stock->withdraw(1, Money::zero()), $stock->withdraw(1, Money::zero()), $stock->withdraw(1, Money::zero())];

        self::assertSame(1_000, Money::sum($costs)->amount());
    }

    public function testSellingWithoutStockUsesTheLastPurchasePriceAndGoesNegative(): void
    {
        $stock = $this->stock();
        $stock->receive(2, Money::cents(200), LotOrigin::Purchase, self::at('2026-01-01'));
        $stock->receive(1, Money::cents(150), LotOrigin::Purchase, self::at('2026-02-01'));

        self::assertSame(200 + 150 + 2 * 150, $stock->withdraw(5, Money::cents(90))->amount());
        self::assertSame(-2, $stock->onHand());
        self::assertTrue($stock->isNegative());
    }

    public function testSellingANeverStockedItemUsesTheFallbackCost(): void
    {
        $stock = $this->stock();

        self::assertSame(180, $stock->withdraw(2, Money::cents(90))->amount());
        self::assertSame(-2, $stock->onHand());
    }

    public function testNewLotFirstCoversUnitsSoldWithoutStock(): void
    {
        $stock = $this->stock();
        $stock->withdraw(3, Money::cents(90));
        $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-03-01'));

        self::assertSame(7, $stock->onHand());
        self::assertSame(700, $stock->remainingValue()->amount());
        self::assertSame(300, $stock->withdraw(3, Money::zero())->amount());
    }

    public function testCancellingAWithdrawalPutsTheUnitsBackInTheLotsTheyCameFrom(): void
    {
        $stock = $this->stock();
        $stock->receive(10, Money::cents(500), LotOrigin::Purchase, self::at('2026-01-01'));
        $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-02-01'));
        $stock->withdraw(12, Money::zero());

        $stock->cancelWithdrawal(4);

        self::assertSame(12, $stock->onHand());
        self::assertSame([2, 10], array_map(static fn (StockLot $lot): int => $lot->remaining(), $stock->lots()));
        self::assertSame(1_000 + 100, $stock->remainingValue()->amount());
    }

    public function testCancellingAWithdrawalBeyondTheLotsOnlyRaisesTheBalance(): void
    {
        $stock = $this->stock();
        $stock->receive(2, Money::cents(200), LotOrigin::Purchase, self::at('2026-01-01'));
        $stock->withdraw(5, Money::cents(90));

        $stock->cancelWithdrawal(2);

        self::assertSame(-1, $stock->onHand());
        self::assertSame(0, $stock->lots()[0]->remaining());
    }

    public function testTakenBackUnitsAreANewReturnLotAtTheirSaleCost(): void
    {
        $orderId = new Ulid();
        $stock = $this->stock();
        $stock->receive(5, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-03-01'));
        $stock->takeBack(2, Money::cents(300), self::at('2026-02-01'), $orderId);

        self::assertSame(7, $stock->onHand());
        self::assertTrue($stock->lots()[0]->isReturnOf($orderId));
        self::assertSame(300, $stock->withdraw(2, Money::zero())->amount());
    }

    public function testCancellingAReturnRemovesItsLotAndTheUnitsItBrought(): void
    {
        $orderId = new Ulid();
        $stock = $this->stock();
        $stock->receive(5, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-01-01'));
        $stock->takeBack(2, Money::cents(300), self::at('2026-02-01'), $orderId);
        $stock->withdraw(6, Money::zero());

        $stock->cancelReturnOf($orderId);

        self::assertSame(-1, $stock->onHand());
        self::assertCount(1, $stock->lots());
        self::assertSame(0, $stock->lots()[0]->remaining());
    }

    public function testCancellingAReturnCountedByALaterInventoryKeepsItsUnits(): void
    {
        $orderId = new Ulid();
        $stock = $this->stock();
        $stock->receive(5, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-01-01'));
        $stock->takeBack(2, Money::cents(300), self::at('2026-02-01'), $orderId);
        $stock->correctTo(7, Money::cents(90), self::at('2026-04-01'));

        $stock->cancelReturnOf($orderId);

        self::assertSame(7, $stock->onHand());
    }

    public function testCancellingAReturnTellsHowManyOfItsUnitsAreKept(): void
    {
        $orderId = new Ulid();
        $stock = $this->stock();
        $stock->receive(5, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-01-01'));
        $stock->takeBack(2, Money::cents(300), self::at('2026-02-01'), $orderId);
        $stock->takeBack(4, Money::cents(300), self::at('2026-02-02'), new Ulid());

        self::assertSame([], $stock->cancelReturnOf($orderId));

        $stock->takeBack(2, Money::cents(300), self::at('2026-02-03'), $orderId);
        $stock->correctTo(11, Money::cents(90), self::at('2026-04-01'));

        self::assertSame([2], array_map(static fn (ReturnedUnits $returned): int => $returned->quantity, $stock->cancelReturnOf($orderId)));
    }

    public function testAbsorbingAnItemBoughtLaterTakesItsUnitCostForNegativeStock(): void
    {
        $target = $this->stock();
        $target->receive(1, Money::cents(100), LotOrigin::Purchase, self::at('2026-01-01'));
        $later = $this->stock();
        $later->receive(1, Money::cents(250), LotOrigin::Purchase, self::at('2026-03-01'));

        $target->absorb($later);

        self::assertSame(100 + 250 + 250, $target->withdraw(3, Money::zero())->amount());
    }

    public function testAbsorbingAnItemBoughtEarlierKeepsTheUnitCostOfTheLaterPurchase(): void
    {
        $target = $this->stock();
        $target->receive(1, Money::cents(250), LotOrigin::Purchase, self::at('2026-03-01'));
        $earlier = $this->stock();
        $earlier->receive(1, Money::cents(100), LotOrigin::Purchase, self::at('2026-01-01'));

        $target->absorb($earlier);

        self::assertSame(100 + 250 + 250, $target->withdraw(3, Money::zero())->amount());
    }

    public function testAbsorbingAnItemKeepsItsOwnUnitCostWhenNeitherHoldsAPurchase(): void
    {
        $target = $this->emptiedAfterPurchaseAt(120);
        $other = $this->emptiedAfterPurchaseAt(250);

        $target->absorb($other);

        self::assertSame(120, $target->withdraw(1, Money::zero())->amount());
    }

    public function testAbsorbingAnItemKeepsTheLaterInventory(): void
    {
        $order = new Ulid();
        $counted = $this->stock();
        $counted->correctTo(0, Money::cents(90), self::at('2026-04-01'));
        $target = $this->stock();

        $target->absorb($counted);
        $counted->absorb($target);

        self::assertTrue($target->countedAfter($order));
        self::assertTrue($counted->countedAfter($order));
    }

    public function testAReturnOfTheAbsorbedItemIsNotCountedByTheCountOfTheItemAbsorbingIt(): void
    {
        $order = new Ulid();
        $source = $this->stock();
        $source->takeBack(2, Money::cents(300), self::at('2026-02-01'), $order);
        $target = $this->stock();
        $target->correctTo(0, Money::cents(90), self::at('2026-04-01'));

        $target->absorb($source);
        $target->cancelReturnOf($order);

        self::assertSame(0, $target->onHand());
    }

    public function testAReturnOfTheItemAbsorbingIsNotCountedByTheCountOfTheAbsorbedItem(): void
    {
        $order = new Ulid();
        $target = $this->stock();
        $target->takeBack(2, Money::cents(300), self::at('2026-02-01'), $order);
        $source = $this->stock();
        $source->correctTo(0, Money::cents(90), self::at('2026-04-01'));

        $target->absorb($source);
        $target->cancelReturnOf($order);

        self::assertSame(0, $target->onHand());
    }

    public function testAReturnCountedByBothItemsStaysCountedWhenAbsorbed(): void
    {
        $order = new Ulid();
        $source = $this->stock();
        $source->takeBack(2, Money::cents(300), self::at('2026-02-01'), $order);
        $source->correctTo(2, Money::cents(90), self::at('2026-04-01'));
        $target = $this->stock();
        $target->correctTo(0, Money::cents(90), self::at('2026-04-02'));

        $target->absorb($source);
        $target->cancelReturnOf($order);

        self::assertSame(2, $target->onHand());
    }

    public function testAReturnCountedByItsOwnItemStaysCountedWhenAbsorbed(): void
    {
        $order = new Ulid();
        $source = $this->stock();
        $source->takeBack(2, Money::cents(300), self::at('2026-02-01'), $order);
        $source->correctTo(2, Money::cents(90), self::at('2026-04-01'));
        $target = $this->stock();

        $target->absorb($source);
        $target->cancelReturnOf($order);

        self::assertSame(2, $target->onHand());
    }

    public function testAStockItemBelongsToItsProductsWorkspace(): void
    {
        self::assertSame($this->sticker->workspace(), $this->stock()->workspace());
    }

    public function testAnInventoryCountsOnlyWhatWasTakenBeforeIt(): void
    {
        $before = new Ulid();
        $stock = $this->stock();
        $stock->correctTo(7, Money::cents(90), self::at('2026-04-01'));

        self::assertTrue($stock->countedAfter($before));
        self::assertFalse($stock->countedAfter(new Ulid()));
    }

    public function testCountingLessWithdrawsTheMissingUnits(): void
    {
        $stock = $this->stock();
        $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-01-01'));

        $correction = $stock->correctTo(7, Money::cents(90), self::at('2026-04-01'));

        self::assertSame(10, $correction->expected);
        self::assertSame(3, $correction->missing());
        self::assertSame(300, $correction->lossCost->amount());
        self::assertSame(7, $stock->onHand());
    }

    public function testCountingMoreAddsUnitsAtTheNextUnitCost(): void
    {
        $stock = $this->stock();
        $stock->receive(4, Money::cents(400), LotOrigin::Purchase, self::at('2026-01-01'));

        $correction = $stock->correctTo(6, Money::cents(90), self::at('2026-04-01'));

        self::assertSame([4, 6], [$correction->expected, $correction->counted]);
        self::assertTrue($correction->lossCost->isZero());
        self::assertSame(6, $stock->onHand());
        self::assertSame(600, $stock->remainingValue()->amount());
    }

    public function testAReceptionAfterACountAddsToTheCountedUnits(): void
    {
        $stock = $this->stock();
        $stock->correctTo(6, Money::cents(90), self::at('2026-04-01'));

        $lot = $stock->restate(new Ulid(), 7, Money::cents(686), self::at('2026-04-02'));

        self::assertSame([13, 7], [$stock->onHand(), $lot?->remaining()]);
        self::assertSame(13, array_sum(array_map(static fn (StockLot $lot): int => $lot->remaining(), $stock->lots())));
    }

    public function testCountingFixesANegativeStock(): void
    {
        $stock = $this->stock();
        $stock->withdraw(2, Money::cents(90));

        $stock->correctTo(3, Money::cents(90), self::at('2026-04-01'));

        self::assertSame(3, $stock->onHand());
        self::assertSame(270, $stock->remainingValue()->amount());
    }

    public function testCountCannotBeNegative(): void
    {
        $this->expectException(NegativeCount::class);

        $this->stock()->correctTo(-1, Money::zero(), self::at('2026-04-01'));
    }

    public function testReceivedQuantityMustBePositive(): void
    {
        $this->expectException(NonPositiveStockQuantity::class);

        $this->stock()->receive(0, Money::cents(100), LotOrigin::Purchase, self::at('2026-01-01'));
    }

    public function testAbsorbingAnotherItemKeepsItsLotsAndBalance(): void
    {
        $tshirt = Costs::bought(Product::create(TestWorkspace::get(), 'TS', 'T-shirt', Money::cents(2_000), TestProductType::get(), TestMoment::get(), ['S', 'M']), 900);
        $small = StockItem::open($tshirt, 'S');
        $small->receive(3, Money::cents(2_700), LotOrigin::Purchase, self::at('2026-01-01'));
        $medium = StockItem::open($tshirt, 'M');
        $medium->withdraw(1, Money::cents(900));

        $medium->absorb($small);

        self::assertSame(2, $medium->onHand());
        self::assertSame(1_800, $medium->remainingValue()->amount());
    }

    public function testLowAtThresholdIncluded(): void
    {
        $stock = $this->stock();
        $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-01-01'));

        self::assertTrue($stock->isLowAt(10));
        self::assertFalse($stock->isLowAt(9));
    }

    public function testStockItemMustMatchAVariantOfTheProduct(): void
    {
        $this->expectException(VariantRequired::class);

        StockItem::open(Product::create(TestWorkspace::get(), 'TS', 'T-shirt', Money::cents(2_000), TestProductType::get(), TestMoment::get(), ['S']), null);
    }

    public function testUnitsSoldWithoutStockAreCoveredBeforeTheNewLotKeepsAny(): void
    {
        $stock = $this->stock();
        $stock->withdraw(3, Money::cents(90));

        $short = $stock->receive(2, Money::cents(200), LotOrigin::Purchase, self::at('2026-03-01'));
        $enough = $stock->receive(5, Money::cents(500), LotOrigin::Purchase, self::at('2026-03-02'));

        self::assertSame([0, 4, 4], [$short->remaining(), $enough->remaining(), $stock->onHand()]);
    }

    public function testACancelledWithdrawalOfOneUnitIsAccepted(): void
    {
        $stock = $this->stock();
        $stock->receive(3, Money::cents(300), LotOrigin::Purchase, self::at('2026-01-01'));
        $stock->withdraw(1, Money::zero());

        $stock->cancelWithdrawal(1);

        self::assertSame([3, 300], [$stock->onHand(), $stock->remainingValue()->amount()]);
        $this->expectException(NonPositiveStockQuantity::class);
        $stock->cancelWithdrawal(0);
    }

    public function testCancellingAReturnTakesItsUnitsOutOfTheLotsTheSaleDrewFrom(): void
    {
        $orderId = new Ulid();
        $stock = $this->stock();
        $stock->receive(5, Money::cents(500), LotOrigin::Purchase, self::at('2026-03-01'));
        $stock->takeBack(2, Money::cents(200), self::at('2026-02-01'), $orderId);
        $stock->withdraw(2, Money::zero());

        $stock->cancelReturnOf($orderId);

        self::assertSame(3, $stock->onHand());
        self::assertSame([3], array_map(static fn (StockLot $lot): int => $lot->remaining(), $stock->lots()));
        self::assertSame(300, $stock->remainingValue()->amount());
    }

    public function testAbsorbingAnItemInDebtKeepsOnlyWhatIsLeftOfTheBalance(): void
    {
        $stock = $this->stock();
        $stock->withdraw(2, Money::cents(90));
        $other = $this->stock();
        $other->receive(5, Money::cents(500), LotOrigin::Purchase, self::at('2026-01-01'));

        $stock->absorb($other);

        self::assertSame([3, 300], [$stock->onHand(), $stock->remainingValue()->amount()]);
    }

    public function testAbsorbingAnItemKeepsTheLastKnownUnitCostOfEachSide(): void
    {
        $known = $this->stock();
        $known->receive(1, Money::cents(120), LotOrigin::Purchase, self::at('2026-01-01'));
        $unknown = $this->stock();
        $other = $this->stock();
        $other->receive(1, Money::cents(250), LotOrigin::Purchase, self::at('2026-01-01'));

        $known->absorb($unknown);
        $unknown->absorb($other);

        self::assertTrue($known->hasKnownUnitCost());
        self::assertSame(120 + 2 * 120, $known->withdraw(3, Money::zero())->amount());
        self::assertSame(250 + 2 * 250, $unknown->withdraw(3, Money::zero())->amount());
    }

    public function testCountingMoreValuesTheFoundUnitsAtTheOldestLotInStockNotAtTheLastPurchase(): void
    {
        $stock = $this->stock();
        $stock->receive(10, Money::cents(1_000), LotOrigin::Purchase, self::at('2026-01-01'));
        $stock->receive(10, Money::cents(2_000), LotOrigin::Purchase, self::at('2026-02-01'));
        $stock->withdraw(5, Money::zero());

        $stock->correctTo(17, Money::zero(), self::at('2026-03-01'));

        self::assertSame(500 + 2_000 + 200, $stock->remainingValue()->amount());
    }

    public function testRestatingAnOrderThatWasNeverReceivedWithNothingReceivesNothing(): void
    {
        $stock = $this->stock();

        self::assertNull($stock->restate(new Ulid(), 0, Money::zero(), self::at('2026-01-01')));
        self::assertSame([0, []], [$stock->onHand(), $stock->lots()]);
    }

    public function testRestatingTheCostOfAnOrderMovesTheCostUsedWhenOutOfStock(): void
    {
        $order = new Ulid();
        $stock = $this->stock();
        $stock->restate($order, 10, Money::cents(1_000), self::at('2026-01-01'));

        $stock->restate($order, 10, Money::cents(2_000), self::at('2026-01-01'));

        self::assertSame(10 * 200 + 2 * 200, $stock->withdraw(12, Money::zero())->amount());
    }

    public function testRestatingASoldOutOrderUpwardsLeavesOnlyTheNewUnitsOnHand(): void
    {
        $order = new Ulid();
        $stock = $this->stock();
        $stock->restate($order, 10, Money::cents(1_000), self::at('2026-01-01'));
        $stock->withdraw(12, Money::zero());

        $lot = $stock->restate($order, 15, Money::cents(1_500), self::at('2026-01-01'));

        self::assertSame([3, 3], [$stock->onHand(), $lot?->remaining()]);
    }

    public function testRestatingBelowWhatWasSoldKeepsNoUnitInTheLot(): void
    {
        $order = new Ulid();
        $stock = $this->stock();
        $stock->restate($order, 100, Money::cents(1_000), self::at('2026-01-01'));
        $stock->withdraw(30, Money::zero());

        $lot = $stock->restate($order, 20, Money::cents(200), self::at('2026-01-01'));

        self::assertSame([-10, 0], [$stock->onHand(), $lot?->remaining()]);
    }

    public function testASingleUnitCanBeRestated(): void
    {
        $order = new Ulid();
        $stock = $this->stock();
        $stock->restate($order, 4, Money::cents(400), self::at('2026-01-01'));

        self::assertSame(1, $stock->restate($order, 1, Money::cents(100), self::at('2026-01-01'))?->quantity());
        self::assertSame($stock->lots()[0], $stock->lotFrom($order));
    }

    public function testStockIsNegativeOnlyBelowZero(): void
    {
        $stock = $this->stock();
        self::assertFalse($stock->isNegative());

        $stock->withdraw(1, Money::zero());
        self::assertTrue($stock->isNegative());
    }

    private function stock(): StockItem
    {
        return StockItem::open($this->sticker, null);
    }

    private static function at(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }

    private function emptiedAfterPurchaseAt(int $unitCostCents): StockItem
    {
        $order = new Ulid();
        $stock = $this->stock();
        $stock->receive(1, Money::cents($unitCostCents), LotOrigin::SupplierOrder, self::at('2026-01-01'), $order);
        $stock->restate($order, 0, Money::zero(), self::at('2026-01-01'));

        return $stock;
    }
}
