<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Product\Domain\Product;
use App\Shared\Domain\Money;
use App\Stock\Domain\AbsorbedLots;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;
use App\Stock\Domain\StockLots;
use App\Tests\Support\Costs;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class StockLotsTest extends TestCase
{
    private StockItem $item;
    private StockLots $lots;

    protected function setUp(): void
    {
        $sticker = Costs::bought(Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get()), 90);
        $this->item = StockItem::open($sticker, null);
        $this->lots = new StockLots(new ArrayCollection());
    }

    public function testLotsAreSortedOldestFirst(): void
    {
        $newer = $this->add(5, 500, '2026-02-01');
        $older = $this->add(5, 500, '2026-01-01');

        self::assertSame([$older, $newer], $this->lots->sorted());
    }

    public function testDrawingTakesFromTheOldestLotsAndPricesWhatItTook(): void
    {
        $this->add(10, 500, '2026-01-01');
        $this->add(10, 1_000, '2026-02-01');

        $consumption = $this->lots->draw(12);

        self::assertSame([12, 700], [$consumption->quantity, $consumption->cost->amount()]);
        self::assertSame(800, $this->lots->remainingValue()->amount());
        self::assertSame(100, $this->lots->nextUnitCost()?->amount());
    }

    public function testDrawingNothingOrANegativeNumberOfUnitsTakesNothing(): void
    {
        $lot = $this->add(4, 400, '2026-01-01');

        self::assertSame([0, 0, 0, 0], [$this->lots->draw(0)->quantity, $this->lots->draw(-3)->quantity, $this->lots->draw(0)->cost->amount(), $this->lots->draw(-3)->cost->amount()]);
        self::assertSame(4, $lot->remaining());
    }

    public function testDrawingMoreThanTheLotsHoldTakesOnlyWhatIsThere(): void
    {
        $this->add(2, 200, '2026-01-01');

        self::assertSame(2, $this->lots->draw(5)->quantity);
        self::assertNull($this->lots->nextUnitCost());
    }

    public function testRebalancingToALowerBalanceConsumesTheOldestUnits(): void
    {
        $first = $this->add(10, 500, '2026-01-01');
        $second = $this->add(10, 1_000, '2026-02-01');

        $this->lots->rebalance(8);

        self::assertSame([0, 8], [$first->remaining(), $second->remaining()]);
    }

    public function testRebalancingToAHigherBalanceRefillsTheNewestLotsFirst(): void
    {
        $first = $this->add(10, 500, '2026-01-01');
        $second = $this->add(10, 1_000, '2026-02-01');
        $this->lots->draw(20);

        $this->lots->rebalance(12);

        self::assertSame([2, 10], [$first->remaining(), $second->remaining()]);
    }

    public function testRebalancingToTheBalanceAlreadyThereChangesNothing(): void
    {
        $first = $this->add(10, 500, '2026-01-01');
        $second = $this->add(10, 1_000, '2026-02-01');
        $this->lots->draw(5);

        $this->lots->rebalance(15);

        self::assertSame([5, 10], [$first->remaining(), $second->remaining()]);
    }

    public function testANegativeBalanceLeavesNoUnitInTheLots(): void
    {
        $lot = $this->add(4, 400, '2026-01-01');

        $this->lots->rebalance(-3);

        self::assertSame(0, $lot->remaining());
    }

    public function testPurchasesAreToldApartFromOtherLots(): void
    {
        $order = new Ulid();
        $this->add(1, 900, '2026-01-01', LotOrigin::Correction);
        $first = $this->add(2, 200, '2026-02-01', LotOrigin::Purchase);
        $last = $this->add(1, 150, '2026-03-01', LotOrigin::SupplierOrder, $order);
        $this->add(1, 50, '2026-04-01', LotOrigin::Return);

        self::assertSame(100, $this->lots->firstPurchaseUnitCost()?->amount());
        self::assertSame($last, $this->lots->latestPurchase());
        self::assertSame($last, $this->lots->lotFrom($order));
        self::assertNull($this->lots->lotFrom(new Ulid()));
        self::assertNotSame($first, $this->lots->latestPurchase());
    }

    public function testNoLotMeansNoPurchaseAndNoValue(): void
    {
        self::assertNull($this->lots->firstPurchaseUnitCost());
        self::assertNull($this->lots->latestPurchase());
        self::assertSame(0, $this->lots->remainingValue()->amount());
    }

    public function testReturnLotsOfAnOrderAreRemovedAndCounted(): void
    {
        $order = new Ulid();
        $this->add(5, 500, '2026-01-01');
        $this->add(2, 300, '2026-02-01', LotOrigin::Return, $order);

        self::assertSame(2, $this->lots->removeReturnsOf($order, static fn (): bool => false));
        self::assertCount(1, $this->lots->sorted());
    }

    public function testMovingSupplierOrderLotsMergesThemIntoTheTargetOrder(): void
    {
        $from = new Ulid();
        $to = new Ulid();
        $this->add(3, 300, '2026-02-01', LotOrigin::SupplierOrder, $from);
        $this->add(2, 400, '2026-01-01', LotOrigin::SupplierOrder, $to);

        $this->lots->move($this->item, $from, $to);

        $merged = $this->lots->lotFrom($to);
        self::assertNull($this->lots->lotFrom($from));
        self::assertSame([5, 700], [$merged?->quantity(), $merged?->totalCost()->amount()]);
        self::assertCount(1, $this->lots->sorted());
    }

    public function testMovingNothingChangesNothing(): void
    {
        $this->add(3, 300, '2026-02-01');

        $this->lots->move($this->item, new Ulid(), new Ulid());

        self::assertCount(1, $this->lots->sorted());
    }

    public function testCopiesOfLotsAreAddedForAnotherItem(): void
    {
        $lot = $this->add(3, 300, '2026-02-01');
        $other = new StockLots(new ArrayCollection());

        new AbsorbedLots($other, $this->item)->add([$lot]);

        self::assertSame([3, 300], [$other->sorted()[0]->quantity(), $other->sorted()[0]->totalCost()->amount()]);
        self::assertNotSame($lot, $other->sorted()[0]);
    }

    public function testARemovedLotIsGone(): void
    {
        $kept = $this->add(5, 500, '2026-01-01');
        $removed = $this->add(5, 500, '2026-02-01');

        $this->lots->remove($removed);

        self::assertSame([$kept], $this->lots->sorted());
    }

    public function testRestatingToASingleUnitKeepsTheLotAndTheLatestOneWinsTheSort(): void
    {
        $order = new Ulid();
        $previous = $this->add(5, 500, '2026-01-01', LotOrigin::SupplierOrder, $order);

        $lot = $this->lots->restate($this->item, $previous, 1, Money::cents(100), new \DateTimeImmutable('2026-01-01'));

        self::assertSame([$lot], $this->lots->sorted());
    }

    public function testAllTheReturnLotsOfAnOrderAreCounted(): void
    {
        $order = new Ulid();
        $this->add(2, 200, '2026-01-01', LotOrigin::Return, $order);
        $this->add(3, 300, '2026-02-01', LotOrigin::Return, $order);
        $this->add(4, 400, '2026-03-01', LotOrigin::Return, new Ulid());

        self::assertSame(5, $this->lots->removeReturnsOf($order, static fn (): bool => false));
        self::assertCount(1, $this->lots->sorted());
    }

    public function testMovingIntoAnOrderWithoutLotsRelabelsTheLot(): void
    {
        $from = new Ulid();
        $to = new Ulid();
        $this->add(5, 500, '2026-01-01', LotOrigin::SupplierOrder, $from);
        $this->lots->draw(2);

        $this->lots->move($this->item, $from, $to);

        $lot = $this->lots->lotFrom($to);
        self::assertSame([5, 3, 500, null], [$lot?->quantity(), $lot?->remaining(), $lot?->totalCost()->amount(), $this->lots->lotFrom($from)]);
    }

    public function testSeveralLotsAreSortedByDateWhateverTheirInsertionOrder(): void
    {
        $third = $this->add(1, 100, '2026-03-01');
        $first = $this->add(1, 100, '2026-01-01');
        $fourth = $this->add(1, 100, '2026-04-01');
        $second = $this->add(1, 100, '2026-02-01');

        self::assertSame([$first, $second, $third, $fourth], $this->lots->sorted());
    }

    public function testAWithdrawalTakesTheOldestLotFirstWhateverTheOrderTheyWereAdded(): void
    {
        $newest = $this->add(1, 300, '2026-03-01');
        $middle = $this->add(1, 200, '2026-02-01');
        $oldest = $this->add(1, 100, '2026-01-01');

        self::assertSame([$oldest, $middle, $newest], $this->lots->sorted());
        self::assertSame(100, $this->lots->draw(1)->cost->amount());
    }

    public function testACopiedLotKeepsWhenItWasReceived(): void
    {
        $lot = $this->add(5, 500, '2026-01-01', LotOrigin::Return, new Ulid());

        $copy = $lot->copyFor($this->item);

        self::assertFalse($copy->id()->equals($lot->id()));
        self::assertTrue($copy->receivedWith()->equals($lot->receivedWith()));
    }

    private function add(int $quantity, int $cents, string $date, LotOrigin $origin = LotOrigin::Purchase, ?Ulid $sourceId = null): StockLot
    {
        $lot = StockLot::received($this->item, $quantity, $quantity, Money::cents($cents), new \DateTimeImmutable($date), $origin, $sourceId);
        $this->lots->add($lot);

        return $lot;
    }
}
