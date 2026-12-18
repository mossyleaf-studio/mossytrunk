<?php

declare(strict_types=1);

namespace App\Tests\Unit\Purchasing\Domain;

use App\Product\Domain\Product;
use App\Purchasing\Domain\Exception\ReceivedQuantityMissing;
use App\Purchasing\Domain\PurchasedItem;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierOrder;
use App\Purchasing\Domain\SupplierOrderLines;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class SupplierOrderLinesTest extends TestCase
{
    private Product $sticker;
    private Product $print;
    private SupplierOrder $order;

    protected function setUp(): void
    {
        $this->sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $this->print = Product::create(TestWorkspace::get(), 'PRI', 'Print', Money::cents(1_500), TestProductType::get(), TestMoment::get());
        $this->order = SupplierOrder::place('CMF-1', Supplier::create(TestWorkspace::get(), 'Imprimerie du Lac', 'contact@lac.test'), new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 100, Money::cents(2_000)),
            new PurchasedItem($this->print->sellable(null), 20, Money::cents(1_000)),
        ]);
    }

    public function testALineIsFoundByItsItem(): void
    {
        $lines = new SupplierOrderLines(new ArrayCollection($this->order->lines()));

        self::assertSame($this->order->lines()[1], $lines->lineFor(new ItemKey($this->print->id(), null)));
        self::assertNull($lines->lineFor(new ItemKey(new Ulid(), null)));
    }

    public function testAMovedItemChangesTheLineThatListedIt(): void
    {
        $flyer = Product::create(TestWorkspace::get(), 'FLY', 'Flyer', Money::cents(100), TestProductType::get(), TestMoment::get());

        $this->order->moveItem(new ItemKey($this->sticker->id(), null), $flyer->sellable(null));

        self::assertSame([$flyer->id()->toRfc4122(), 'Flyer', 100, 20], [$this->order->lines()[0]->productId()->toRfc4122(), $this->order->lines()[0]->label(), $this->order->lines()[0]->orderedQuantity(), $this->order->lines()[1]->orderedQuantity()]);
    }

    public function testAMovedItemJoinsTheLineOfTheTargetAlreadyInTheOrder(): void
    {
        $this->order->moveItem(new ItemKey($this->sticker->id(), null), $this->print->sellable(null));

        self::assertCount(1, $this->order->lines());
        self::assertSame([120, 3_000], [$this->order->lines()[0]->orderedQuantity(), $this->order->lines()[0]->totalPrice()->amount()]);
    }

    public function testAMovedItemJoiningALineSharesTheDeliveryFeesAgain(): void
    {
        $order = SupplierOrder::place('CMF-2', Supplier::create(TestWorkspace::get(), 'Imprimerie du Lac', 'contact@lac.test'), new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($this->sticker->sellable(null), 100, Money::cents(2_000)),
            new PurchasedItem($this->print->sellable(null), 20, Money::cents(1_000)),
        ], null, Money::cents(600));
        self::assertSame([300, 300], array_map(static fn ($line): int => $line->feesShare()->amount(), $order->lines()));

        $order->moveItem(new ItemKey($this->sticker->id(), null), $this->print->sellable(null));

        self::assertSame([600], array_map(static fn ($line): int => $line->feesShare()->amount(), $order->lines()));
    }

    public function testAnItemTheOrderDoesNotListIsLeftAlone(): void
    {
        $this->order->moveItem(new ItemKey(new Ulid(), null), $this->print->sellable(null));

        self::assertCount(2, $this->order->lines());
    }

    public function testReplacingTheLinesDropsTheOnesBefore(): void
    {
        $collection = new ArrayCollection($this->order->lines());

        new SupplierOrderLines($collection)->replace($this->order, [new PurchasedItem($this->print->sellable(null), 5, Money::cents(500))]);

        self::assertCount(1, $collection);
        self::assertSame(5, $collection->get(0)?->orderedQuantity());
    }

    public function testLinesAreSortedByTheirPositionInTheOrder(): void
    {
        $later = $this->order->lines()[0]->copyInto($this->order, 5);
        $sooner = $this->order->lines()[1]->copyInto($this->order, 2);

        self::assertSame([$sooner, $later], new SupplierOrderLines(new ArrayCollection([$later, $sooner]))->sorted());
    }

    public function testTheLinesOfAReceivedOrderTakeTheirReceivedQuantityOrAreRefused(): void
    {
        $this->order->receive(array_combine(
            array_map(static fn ($line): string => (string) $line->id(), $this->order->lines()),
            [100, 20],
        ), new \DateTimeImmutable('2026-09-10'));
        $collection = new ArrayCollection($this->order->lines());
        $lines = new SupplierOrderLines($collection);

        $lines->replace($this->order, [new PurchasedItem($this->print->sellable(null), 5, Money::cents(500), 4)]);

        self::assertSame(4, $collection->get(0)?->receivedQuantity());
        $this->expectException(ReceivedQuantityMissing::class);
        $lines->replace($this->order, [new PurchasedItem($this->print->sellable(null), 5, Money::cents(500))]);
    }
}
