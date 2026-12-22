<?php

declare(strict_types=1);

namespace App\Tests\Unit\Purchasing\Domain;

use App\Product\Domain\Product;
use App\Purchasing\Domain\Currency;
use App\Purchasing\Domain\Exception\DiscountExceedsLines;
use App\Purchasing\Domain\Exception\EmptySupplierName;
use App\Purchasing\Domain\Exception\EmptySupplierOrder;
use App\Purchasing\Domain\Exception\NegativeReceivedQuantity;
use App\Purchasing\Domain\Exception\NonPositiveLeadTime;
use App\Purchasing\Domain\Exception\NonPositiveOrderedQuantity;
use App\Purchasing\Domain\Exception\OrderedTwice;
use App\Purchasing\Domain\Exception\PriceGroupTooLong;
use App\Purchasing\Domain\Exception\ReceivedQuantityMissing;
use App\Purchasing\Domain\Exception\SupplierOrderAlreadyReceived;
use App\Purchasing\Domain\Exception\SupplierOrderNotReceived;
use App\Purchasing\Domain\Exception\SupplierOrdersNotMergeable;
use App\Purchasing\Domain\Exception\SupplierReferenceTooLong;
use App\Purchasing\Domain\Exception\UnknownProductPurchased;
use App\Purchasing\Domain\ExchangeRate;
use App\Purchasing\Domain\PurchasedItem;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierOrder;
use App\Purchasing\Domain\SupplierOrderLine;
use App\Purchasing\Domain\SupplierOrderStatus;
use App\Reference\Domain\ReferenceSubject;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Exception\EmptyReference;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Exception\ReferenceTooLong;
use App\Shared\Domain\Money;
use App\Shared\Domain\Reference;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\Json;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use App\Tests\Unit\Shared\Domain\CostAllocationTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SupplierOrderTest extends TestCase
{
    private Supplier $printer;
    private Product $sticker;
    private Product $print;

    protected function setUp(): void
    {
        $this->printer = Supplier::create(TestWorkspace::get(), 'Imprimerie du Lac', 'contact@lac.test');
        $this->sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $this->print = Product::create(TestWorkspace::get(), 'PRI', 'Print', Money::cents(1_500), variants: ['A5', 'A4'], type: TestProductType::get(), now: TestMoment::get());
    }

    public function testAnOrderStartsOrderedWithItsTotal(): void
    {
        $order = $this->order();

        self::assertSame(SupplierOrderStatus::Ordered, $order->status());
        self::assertSame(3_000, $order->total()->amount());
        self::assertSame(120, $order->orderedUnits());
        self::assertSame(TestWorkspace::get(), $order->workspace());
        self::assertSame(20, $order->lines()[0]->plannedUnitCost()->amount());
        self::assertSame('CMF-1', $order->reference());
    }

    public function testItsReferenceCanBeChangedAndFollowsItsOrderDate(): void
    {
        $order = $this->order();

        $order->changeReference(Reference::of(' CMF-9 '));

        self::assertSame('CMF-9', $order->reference());
        self::assertEquals(ReferenceSubject::at(BusinessTime::midnightOfDate($order->orderedOn())), $order->referenceSubject());
    }

    public function testItsReferenceIsRequiredAndShortAtPlacementToo(): void
    {
        DomainExceptions::assertThrown(new EmptyReference(), fn () => SupplierOrder::place(' ', $this->printer, new \DateTimeImmutable('2026-07-01'), [new PurchasedItem($this->sticker->sellable(null), 10, Money::cents(100))]));
        DomainExceptions::assertThrown(new ReferenceTooLong(64), fn () => SupplierOrder::place(str_repeat('A', 65), $this->printer, new \DateTimeImmutable('2026-07-01'), [new PurchasedItem($this->sticker->sellable(null), 10, Money::cents(100))]));
    }

    public function testReceivingRecomputesTheUnitCostFromWhatActuallyArrived(): void
    {
        $order = $this->order();
        [$stickers, $prints] = $order->lines();

        $received = $order->receive([(string) $stickers->id() => 125, (string) $prints->id() => 18], new \DateTimeImmutable('2026-09-10'));

        self::assertSame(SupplierOrderStatus::Received, $order->status());
        self::assertCount(2, $received);
        self::assertSame(16, $stickers->unitCost()?->amount());
        self::assertSame(56, $prints->unitCost()?->amount());
        self::assertSame(143, $order->receivedUnits());
    }

    public function testNothingReceivedMeansNoStockAndNoUnitCost(): void
    {
        $order = $this->order();
        [$stickers, $prints] = $order->lines();

        $received = $order->receive([(string) $stickers->id() => 100, (string) $prints->id() => 0], new \DateTimeImmutable('2026-09-10'));

        self::assertSame([$stickers], $received);
        self::assertNull($prints->unitCost());
    }

    public function testGlobalDiscountFollowsLinePricesAndDeliveryFeesAreSharedEqually(): void
    {
        $order = SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 100, Money::cents(3_000)),
            new PurchasedItem($this->print->sellable('A4'), 10, Money::cents(1_000)),
        ], Money::cents(400), Money::cents(500));
        [$stickers, $prints] = $order->lines();

        self::assertSame(4_000, $order->subtotal()->amount());
        self::assertSame(4_100, $order->total()->amount());
        self::assertSame(3_000 - 300 + 250, $stickers->landedCost()->amount());
        self::assertSame(1_000 - 100 + 250, $prints->landedCost()->amount());
        self::assertSame(115, $prints->plannedUnitCost()->amount());

        $order->receive([(string) $stickers->id() => 100, (string) $prints->id() => 5], new \DateTimeImmutable('2026-09-10'));

        self::assertSame(230, $prints->unitCost()?->amount());
    }

    public function testFiveEurosOfDeliveryOverFiveLinesAddOneEuroToEach(): void
    {
        $products = array_map(static fn (int $index): Product => Product::create(TestWorkspace::get(), "P$index", "Produit $index", Money::cents(100), TestProductType::get(), TestMoment::get()), range(1, 5));
        $order = SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), array_map(
            static fn (Product $product): PurchasedItem => new PurchasedItem($product->sellable(null), 10, Money::cents(1_000)),
            $products,
        ), deliveryFees: Money::cents(500));

        self::assertSame([1_100, 1_100, 1_100, 1_100, 1_100], array_map(static fn (SupplierOrderLine $line): int => $line->landedCost()->amount(), $order->lines()));
    }

    /**
     * @return iterable<string, array{list<int>, int, int, list<int>}>
     */
    public static function landedCases(): iterable
    {
        foreach (CostAllocationTest::fixture('landedCosts') as $index => $case) {
            yield (string) $index => [
                CostAllocationTest::ints($case, 'prices'),
                Json::int($case, 'discount'),
                Json::int($case, 'deliveryFees'),
                CostAllocationTest::ints($case, 'expected'),
            ];
        }
    }

    /**
     * @param list<int> $prices
     * @param list<int> $expected
     */
    #[DataProvider('landedCases')]
    public function testLandedCostsMatchTheSharedFixture(array $prices, int $discount, int $deliveryFees, array $expected): void
    {
        $items = [];
        foreach ($prices as $position => $price) {
            $product = Product::create(TestWorkspace::get(), "P$position", "Produit $position", Money::cents(100), TestProductType::get(), TestMoment::get());
            $items[] = new PurchasedItem($product->sellable(null), 1, Money::cents($price));
        }

        $order = SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), $items, Money::cents($discount), Money::cents($deliveryFees));

        self::assertSame($expected, array_map(static fn (SupplierOrderLine $line): int => $line->landedCost()->amount(), $order->lines()));
    }

    public function testGlobalDiscountCannotExceedTheLines(): void
    {
        $this->expectException(DiscountExceedsLines::class);

        SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 1, Money::cents(100)),
        ], Money::cents(101));
    }

    public function testEveryLineMustBeCounted(): void
    {
        $order = $this->order();

        $this->expectException(ReceivedQuantityMissing::class);

        $order->receive([(string) $order->lines()[0]->id() => 100], new \DateTimeImmutable('2026-09-10'));
    }

    public function testAnOrderIsReceivedOnce(): void
    {
        $order = $this->order();
        $this->receiveAll($order, '2026-09-10');

        $this->expectException(SupplierOrderAlreadyReceived::class);

        $this->receiveAll($order, '2026-09-11');
    }

    public function testAnItemIsOrderedOnce(): void
    {
        $this->expectException(OrderedTwice::class);

        SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 10, Money::cents(200)),
            new PurchasedItem($this->sticker->sellable(null), 5, Money::cents(100)),
        ]);
    }

    public function testAnOrderHasAtLeastOneLine(): void
    {
        $this->expectException(EmptySupplierOrder::class);

        SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), []);
    }

    public function testSupplierNameIsRequired(): void
    {
        $this->expectException(EmptySupplierName::class);

        Supplier::create(TestWorkspace::get(), '  ');
    }

    public function testASupplierHasNoLeadTimeUntilOneIsGiven(): void
    {
        self::assertNull($this->printer->leadDays());

        $supplier = Supplier::create(TestWorkspace::get(), 'Atelier Textile', leadDays: 10);
        self::assertSame(10, $supplier->leadDays());

        $supplier->describe('Atelier Textile', null, null, 14);
        self::assertSame(14, $supplier->leadDays());

        $supplier->describe('Atelier Textile', null, null, null);
        self::assertNull($supplier->leadDays());
    }

    public function testASupplierLeadTimeIsAtLeastOneDay(): void
    {
        $this->expectException(NonPositiveLeadTime::class);

        $this->printer->describe('Imprimerie du Lac', null, null, 0);
    }

    public function testASupplierReferenceOfOneHundredCharactersIsAllowedWhateverTheirWeight(): void
    {
        $order = $this->order();

        $order->referToSupplierOrder(str_repeat('é', 100));

        self::assertSame(100, mb_strlen((string) $order->supplierReference()));
    }

    public function testOnlyTheLinesThatArrivedAreReturnedAsReceived(): void
    {
        $order = $this->order();
        [$stickers, $prints] = $order->lines();

        $received = $order->receive([(string) $stickers->id() => 0, (string) $prints->id() => 18], new \DateTimeImmutable('2026-09-10'));

        self::assertSame([$prints], $received);
    }

    public function testNothingIsReceivedUntilTheOrderArrives(): void
    {
        self::assertSame(0, $this->order()->receivedUnits());
    }

    public function testAnItemOfAnUnknownProductCannotBePurchased(): void
    {
        $this->expectException(UnknownProductPurchased::class);

        new PurchasedItem(SellableItem::unknown('Mystery', Money::cents(100)), 1, Money::cents(100));
    }

    public function testAbsorbedLinesLeaveTheOtherOrderIntact(): void
    {
        $order = $this->order();
        $other = SupplierOrder::place('CMF-2', $this->printer, new \DateTimeImmutable('2026-09-01'), [new PurchasedItem($this->print->sellable('A5'), 10, Money::cents(500))]);
        $otherLine = $other->lines()[0];
        $otherLineId = (string) $otherLine->id();

        $order->absorb($other);

        self::assertSame($otherLineId, (string) $other->lines()[0]->id());
        self::assertNotSame($otherLine, $order->lines()[2]);
        self::assertSame(10, $order->lines()[2]->orderedQuantity());
    }

    public function testAbsorbingLinesAddsWhatWasReceivedOnlyWhenSomethingWas(): void
    {
        [$none, $other] = [$this->order()->lines()[0], $this->order()->lines()[0]];
        $three = $this->receivedLine(3);
        $five = $this->receivedLine(5);

        $none->absorb($other);
        self::assertNull($none->receivedQuantity());

        $three->absorb($other);
        self::assertSame(3, $three->receivedQuantity());

        $other->absorb($five);
        self::assertSame(5, $other->receivedQuantity());

        $three->absorb($five);
        self::assertSame(8, $three->receivedQuantity());
    }

    public function testAnOrderedQuantityIsPositive(): void
    {
        $this->expectException(NonPositiveOrderedQuantity::class);

        SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), [new PurchasedItem($this->sticker->sellable(null), 0, Money::cents(100))]);
    }

    public function testAReceivedQuantityIsNeverNegative(): void
    {
        $order = $this->order();

        $this->expectException(NegativeReceivedQuantity::class);

        $order->receive([(string) $order->lines()[0]->id() => -1, (string) $order->lines()[1]->id() => 0], new \DateTimeImmutable('2026-09-10'));
    }

    private function order(): SupplierOrder
    {
        return SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 100, Money::cents(2_000)),
            new PurchasedItem($this->print->sellable('A4'), 20, Money::cents(1_000)),
        ]);
    }

    public function testTheSupplierReferenceIsOptionalTrimmedAndShort(): void
    {
        $order = $this->order();
        self::assertNull($order->supplierReference());

        $order->referToSupplierOrder('  CMD-4521 ');
        self::assertSame('CMD-4521', $order->supplierReference());

        $order->referToSupplierOrder(' ');
        self::assertNull($order->supplierReference());

        $this->expectException(SupplierReferenceTooLong::class);
        $order->referToSupplierOrder(str_repeat('X', 101));
    }

    public function testALineKeepsItsTrimmedPriceGroupAndABlankOneMeansNone(): void
    {
        $order = SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 10, Money::cents(500), group: '  Faune '),
            new PurchasedItem($this->print->sellable('A5'), 10, Money::cents(500), group: '   '),
            new PurchasedItem($this->print->sellable('A4'), 10, Money::cents(500)),
        ]);

        self::assertSame(['Faune', null, null], array_map(static fn (SupplierOrderLine $line): ?string => $line->priceGroup(), $order->lines()));
    }

    public function testAPriceGroupOfOneHundredCharactersIsAllowedButNotMore(): void
    {
        $item = static fn (Product $product, string $group): PurchasedItem => new PurchasedItem($product->sellable(null), 1, Money::cents(100), group: $group);

        $order = SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), [$item($this->sticker, str_repeat('é', 100))]);
        self::assertSame(100, mb_strlen((string) $order->lines()[0]->priceGroup()));

        $this->expectException(PriceGroupTooLong::class);
        SupplierOrder::place('CMF-2', $this->printer, new \DateTimeImmutable('2026-09-01'), [$item($this->sticker, str_repeat('é', 101))]);
    }

    public function testAbsorbingLinesKeepsTheGroupOfTheKeptLineAndOfTheAppendedOnes(): void
    {
        $order = SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 10, Money::cents(500), group: 'Faune'),
            new PurchasedItem($this->print->sellable('A5'), 10, Money::cents(500)),
        ]);
        $other = SupplierOrder::place('CMF-2', $this->printer, new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 5, Money::cents(100), group: 'Autre'),
            new PurchasedItem($this->print->sellable('A5'), 5, Money::cents(100), group: 'Faune'),
            new PurchasedItem($this->print->sellable('A4'), 5, Money::cents(100), group: 'Faune'),
        ]);

        $order->absorb($other);

        self::assertSame(['Faune', null, 'Faune'], array_map(static fn (SupplierOrderLine $line): ?string => $line->priceGroup(), $order->lines()));
    }

    public function testAbsorbingAnOrderJoinsTheSupplierReferences(): void
    {
        $order = $this->order();
        $order->absorb($this->referredOrder(null));
        self::assertNull($order->supplierReference());

        $order->absorb($this->referredOrder('CMD-1'));
        self::assertSame('CMD-1', $order->supplierReference());

        $order->absorb($this->referredOrder('CMD-1'));
        self::assertSame('CMD-1', $order->supplierReference());

        $order->absorb($this->referredOrder('CMD-2'));
        self::assertSame('CMD-1, CMD-2', $order->supplierReference());
    }

    public function testAbsorbingAnOrderWhoseJoinedReferencesAreTooLongChangesNothing(): void
    {
        $order = $this->referredOrder('CMD-1');
        $lines = \count($order->lines());

        try {
            $order->absorb($this->referredOrder(str_repeat('X', 95)));
            self::fail('The orders were merged.');
        } catch (SupplierOrdersNotMergeable $exception) {
            self::assertSame(['reason' => 'supplier_reference_too_long'], $exception->parameters());
        }

        self::assertSame('CMD-1', $order->supplierReference());
        self::assertCount($lines, $order->lines());
    }

    public function testAbsorbingAnOrderJoiningReferencesUpToTheLimitIsAllowed(): void
    {
        $order = $this->referredOrder('CMD-1');

        $order->absorb($this->referredOrder(str_repeat('X', 100 - \strlen('CMD-1, '))));

        self::assertSame(100, mb_strlen((string) $order->supplierReference()));
    }

    public function testAbsorbingAnOrderKeepsTheEarliestDatesAndAddsLinesDiscountsAndFees(): void
    {
        $order = SupplierOrder::place('CMF-1', $this->printer, new \DateTimeImmutable('2026-09-05'), [new PurchasedItem($this->sticker->sellable(null), 100, Money::cents(2_000))], Money::cents(100), Money::cents(200));
        $other = SupplierOrder::place('CMF-2', $this->printer, new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 50, Money::cents(1_000)),
            new PurchasedItem($this->print->sellable('A5'), 10, Money::cents(500)),
        ], Money::cents(50), Money::cents(300));

        $order->absorb($other);

        self::assertSame('2026-09-01', $order->orderedOn()->format('Y-m-d'));
        self::assertSame([150, 10], array_map(static fn (SupplierOrderLine $line): int => $line->orderedQuantity(), $order->lines()));
        self::assertSame([150, 500], [$order->discount()->amount(), $order->deliveryFees()->amount()]);
    }

    public function testAbsorbingReceivedOrdersKeepsTheEarliestReception(): void
    {
        $order = $this->order();
        $other = $this->order();
        $this->receiveAll($order, '2026-09-12');
        $this->receiveAll($other, '2026-09-10');

        $order->absorb($other);

        self::assertSame('2026-09-10', $order->receivedAt()?->format('Y-m-d'));
    }

    public function testANegativeDiscountIsRefused(): void
    {
        $this->expectException(NegativeAmount::class);
        $this->order()->revise($this->printer, new \DateTimeImmutable('2026-09-01'), [new PurchasedItem($this->sticker->sellable(null), 1, Money::cents(100))], Money::cents(-1));
    }

    public function testNegativeDeliveryFeesAreRefused(): void
    {
        $this->expectException(NegativeAmount::class);
        $this->order()->revise($this->printer, new \DateTimeImmutable('2026-09-01'), [new PurchasedItem($this->sticker->sellable(null), 1, Money::cents(100))], null, Money::cents(-1));
    }

    public function testAnOrderNotYetReceivedCannotBeRedated(): void
    {
        $order = $this->order();

        $this->expectException(SupplierOrderNotReceived::class);
        $order->redateReception(new \DateTimeImmutable('2026-09-10'));
    }

    /**
     * @return iterable<string, array{\Closure(self, SupplierOrder): SupplierOrder, string}>
     */
    public static function unmergeableOrders(): iterable
    {
        yield 'itself' => [static fn (self $test, SupplierOrder $order): SupplierOrder => $order, 'same_order'];
        yield 'another supplier' => [static fn (self $test, SupplierOrder $order): SupplierOrder => SupplierOrder::place('CMF-2', Supplier::create(TestWorkspace::get(), 'Autre', null), new \DateTimeImmutable('2026-09-01'), [new PurchasedItem($test->sticker->sellable(null), 1, Money::cents(100))]), 'different_supplier'];
        yield 'another status' => [static function (self $test, SupplierOrder $order): SupplierOrder {
            $other = $test->order();
            $test->receiveAll($other, '2026-09-10');

            return $other;
        }, 'different_status'];
        yield 'another currency' => [static function (self $test, SupplierOrder $order): SupplierOrder {
            $other = $test->order();
            $other->priceIn(ExchangeRate::of(Currency::Dollar, 900_000));

            return $other;
        }, 'different_currency'];
        yield 'another exchange rate' => [static function (self $test, SupplierOrder $order): SupplierOrder {
            $order->priceIn(ExchangeRate::of(Currency::Dollar, 900_000));
            $other = $test->order();
            $other->priceIn(ExchangeRate::of(Currency::Dollar, 950_000));

            return $other;
        }, 'different_currency'];
        yield 'references too long once joined' => [static function (self $test, SupplierOrder $order): SupplierOrder {
            $order->referToSupplierOrder('CMD-1');

            return $test->referredOrder(str_repeat('X', 95));
        }, 'supplier_reference_too_long'];
    }

    /**
     * @param \Closure(self, SupplierOrder): SupplierOrder $other
     */
    #[DataProvider('unmergeableOrders')]
    public function testOnlyOrdersOfTheSameSupplierStatusAndCurrencyCanBeMerged(\Closure $other, string $reason): void
    {
        $order = $this->order();

        try {
            $order->absorb($other($this, $order));
            self::fail('The orders were merged.');
        } catch (SupplierOrdersNotMergeable $exception) {
            self::assertSame(['reason' => $reason], $exception->parameters());
        }
    }

    private function receivedLine(int $quantity): SupplierOrderLine
    {
        $order = $this->order();
        $line = $order->lines()[0];
        $order->receive([(string) $line->id() => $quantity, (string) $order->lines()[1]->id() => 0], new \DateTimeImmutable('2026-09-10'));

        return $line;
    }

    private function referredOrder(?string $supplierReference): SupplierOrder
    {
        $order = $this->order();
        $order->referToSupplierOrder($supplierReference);

        return $order;
    }

    private function receiveAll(SupplierOrder $order, string $on): void
    {
        $order->receive(array_combine(
            array_map(static fn (SupplierOrderLine $line): string => (string) $line->id(), $order->lines()),
            array_map(static fn (SupplierOrderLine $line): int => $line->orderedQuantity(), $order->lines()),
        ), new \DateTimeImmutable($on));
    }
}
