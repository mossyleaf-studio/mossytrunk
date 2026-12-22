<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Product\Domain\Product;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Stock\Domain\Exception\InconsistentLotRemaining;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;
use App\Tests\Support\Costs;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class StockLotTest extends TestCase
{
    private StockItem $item;

    protected function setUp(): void
    {
        $sticker = Costs::bought(Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get()), 90);
        $this->item = StockItem::open($sticker, null);
    }

    public function testALotCannotHoldMoreUnitsThanItReceived(): void
    {
        $this->expectException(InconsistentLotRemaining::class);

        $this->lot(5, 6);
    }

    public function testALotCannotHoldANegativeNumberOfUnits(): void
    {
        $this->expectException(InconsistentLotRemaining::class);

        $this->lot(5, -1);
    }

    public function testALotCannotCostLessThanNothing(): void
    {
        $this->expectException(NegativeAmount::class);

        StockLot::received($this->item, 1, 1, Money::cents(-1), new \DateTimeImmutable('2026-01-01'), LotOrigin::Purchase, null);
    }

    public function testALotMayBeEmptyOrFull(): void
    {
        self::assertSame(0, $this->lot(5, 0)->remaining());
        self::assertSame(5, $this->lot(5, 5)->remaining());
    }

    public function testARestatedLotKeepsWhatWasNotSoldOfTheOldOne(): void
    {
        $previous = $this->lot(100, 70);

        self::assertSame(120, $this->restated($previous, 150)->remaining());
        self::assertSame(20, $this->restated($previous, 50)->remaining());
        self::assertSame(0, $this->restated($previous, 20)->remaining());
    }

    public function testMergingLotsAddsUnitsRemainingAndCostAndKeepsTheEarliestDate(): void
    {
        $order = new Ulid();
        $moved = StockLot::received($this->item, 5, 3, Money::cents(500), new \DateTimeImmutable('2026-02-01'), LotOrigin::SupplierOrder, new Ulid());
        $kept = StockLot::received($this->item, 2, 1, Money::cents(300), new \DateTimeImmutable('2026-01-01'), LotOrigin::SupplierOrder, $order);

        $alone = StockLot::mergedFrom($this->item, $moved, null, $order);
        $merged = StockLot::mergedFrom($this->item, $moved, $kept, $order);

        self::assertSame([5, 3, 500, '2026-02-01'], [$alone->quantity(), $alone->remaining(), $alone->totalCost()->amount(), $alone->receivedAt()->format('Y-m-d')]);
        self::assertSame([7, 4, 800, '2026-01-01'], [$merged->quantity(), $merged->remaining(), $merged->totalCost()->amount(), $merged->receivedAt()->format('Y-m-d')]);
        self::assertTrue($merged->isFrom($order));
    }

    public function testConsumingUnitByUnitPricesEveryUnitAndTheCostsAddUpToWhatWasPaid(): void
    {
        $lot = StockLot::received($this->item, 3, 3, Money::cents(1_000), new \DateTimeImmutable('2026-01-01'), LotOrigin::Purchase, null);

        $costs = [$lot->consume(1)->cost->amount(), $lot->consume(1)->cost->amount(), $lot->consume(1)->cost->amount()];

        self::assertSame([333, 334, 333], $costs);
    }

    public function testALotIsOnlyFromTheSupplierOrderThatReceivedIt(): void
    {
        $order = new Ulid();
        $date = new \DateTimeImmutable('2026-01-01');
        $returned = StockLot::received($this->item, 1, 1, Money::cents(100), $date, LotOrigin::Return, $order);
        $unsourced = StockLot::received($this->item, 1, 1, Money::cents(100), $date, LotOrigin::SupplierOrder, null);
        $ordered = StockLot::received($this->item, 1, 1, Money::cents(100), $date, LotOrigin::SupplierOrder, $order);

        self::assertFalse($returned->isFrom($order));
        self::assertFalse($unsourced->isFrom($order));
        self::assertTrue($ordered->isFrom($order));
        self::assertFalse($ordered->isReturnOf($order));
        self::assertTrue($returned->isReturnOf($order));
        self::assertFalse(StockLot::received($this->item, 1, 1, Money::cents(100), $date, LotOrigin::Return, null)->isReturnOf($order));
    }

    public function testLotsReceivedAtTheSameMomentComeInTheOrderOfTheirCreation(): void
    {
        $first = $this->lot(1, 1);
        $second = $this->lot(1, 1);

        self::assertLessThan(0, $first->compareTo($second));
        self::assertGreaterThan(0, $second->compareTo($first));
        self::assertSame(0, $first->compareTo($first));
    }

    public function testAnEarlierReceptionComesFirstWhateverTheCreationOrder(): void
    {
        $created = $this->lot(1, 1);
        $earlier = StockLot::received($this->item, 1, 1, Money::cents(500), new \DateTimeImmutable('2025-12-31'), LotOrigin::Purchase, null);

        self::assertLessThan(0, $earlier->compareTo($created));
        self::assertGreaterThan(0, $created->compareTo($earlier));
    }

    public function testConsumingOrRefillingANonPositiveNumberOfUnitsChangesNothing(): void
    {
        $lot = $this->lot(5, 3);

        self::assertSame([0, 0, 0, 0], [$lot->consume(0)->quantity, $lot->consume(-2)->quantity, $lot->refill(0), $lot->refill(-2)]);
        self::assertSame(3, $lot->remaining());
    }

    private function restated(StockLot $previous, int $quantity): StockLot
    {
        return StockLot::restated($this->item, $previous, $quantity, Money::cents(500), new \DateTimeImmutable('2026-01-01'));
    }

    private function lot(int $quantity, int $remaining): StockLot
    {
        return StockLot::received($this->item, $quantity, $remaining, Money::cents(500), new \DateTimeImmutable('2026-01-01'), LotOrigin::Purchase, null);
    }
}
