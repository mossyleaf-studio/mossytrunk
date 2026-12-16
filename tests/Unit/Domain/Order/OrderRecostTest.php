<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Order;

use App\Domain\Event\Event;
use App\Domain\Order\Basket;
use App\Domain\Order\EventReference;
use App\Domain\Order\Exception\RefundedOrderLocked;
use App\Domain\Order\ImportedReceipt;
use App\Domain\Order\NoChannelCharges;
use App\Domain\Order\Order;
use App\Domain\Order\OrderedItem;
use App\Domain\Order\OrderSupply;
use App\Domain\Order\PaymentMethod;
use App\Domain\Product\Product;
use App\Domain\Sales\ChannelKind;
use App\Domain\Sales\SalesChannel;
use App\Domain\Shared\DateRange;
use App\Domain\Shared\ItemKey;
use App\Domain\Shared\Money;
use App\Domain\Shared\SellableItem;
use App\Domain\Stock\LotRevision;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class OrderRecostTest extends TestCase
{
    private SalesChannel $channel;
    private Product $sticker;
    private Product $sleeve;
    private LotRevision $revision;

    protected function setUp(): void
    {
        $this->channel = SalesChannel::open(TestWorkspace::get(), 'Boutique', TestMoment::get(), ChannelKind::Direct);
        $this->sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $this->sleeve = Product::supply(TestWorkspace::get(), 'SLV', 'Pochette', TestProductType::get(), TestMoment::get(), ['S', 'M']);
        $this->channel->offerSupplies([$this->sleeve]);
        $this->revision = new LotRevision(Money::cents(2_000), 100, Money::cents(1_000), 30);
    }

    public function testEachLineOfTheSameProductGetsTheCostOfItsOwnQuantity(): void
    {
        $order = $this->orderOfTwoLines(40, 20);
        $total = $order->total();

        self::assertSame(2, $order->recost(new ItemKey($this->sticker->id(), null), $this->revision->newCostOf(...)));

        self::assertSame([67, 33], $this->lineCosts($order));
        self::assertSame(100, $order->costOfGoods()->amount());
        self::assertTrue($total->equals($order->total()));
    }

    public function testALineWhoseCostDidNotComeFromTheLotKeepsIt(): void
    {
        $order = $this->orderOfTwoLines(40, 50);
        $profit = $order->profit();

        self::assertSame(1, $order->recost(new ItemKey($this->sticker->id(), null), $this->revision->newCostOf(...)));

        self::assertSame([67, 50], $this->lineCosts($order));
        self::assertSame(117, $order->costOfGoods()->amount());
        self::assertSame($profit->amount() - 27, $order->profit()->amount());
    }

    public function testAnotherVariantAndAnotherProductKeepTheirCostEvenWhenItMatchesTheLot(): void
    {
        $tshirt = Product::create(TestWorkspace::get(), 'TS', 'T-shirt', Money::cents(2_000), TestProductType::get(), TestMoment::get(), ['S', 'M']);
        $print = Product::create(TestWorkspace::get(), 'PRT', 'Print', Money::cents(500), TestProductType::get(), TestMoment::get());
        $order = Order::placeOn('CMD-1', $this->channel->id(), $this->channel->workspace(), new \DateTimeImmutable('2026-07-10'), new Basket([
            (new OrderedItem($tshirt->sellable('S'), 2))->costing(Money::cents(40)),
            (new OrderedItem($tshirt->sellable('M'), 2))->costing(Money::cents(40)),
            (new OrderedItem($print->sellable(null), 2))->costing(Money::cents(40)),
        ]), new NoChannelCharges());

        self::assertSame(1, $order->recost(new ItemKey($tshirt->id(), 'S'), $this->revision->newCostOf(...)));

        self::assertSame([67, 40, 40], $this->lineCosts($order));
        self::assertSame(147, $order->costOfGoods()->amount());
    }

    public function testEachSupplyGetsTheCostOfItsOwnQuantityAndOnlyTheRevisedVariantChanges(): void
    {
        $order = $this->orderUsing([['S', 2, 40], ['M', 2, 40]]);
        $profit = $order->profit();

        self::assertSame(1, $order->recost(new ItemKey($this->sleeve->id(), 'S'), $this->revision->newCostOf(...)));

        self::assertSame([67, 40], $this->supplyCosts($order));
        self::assertSame(107, $order->suppliesCost()->amount());
        self::assertSame($profit->amount() - 27, $order->profit()->amount());
    }

    public function testTheSuppliesOfSeveralOrdersFollowOnlyWhenTheirCostCameFromTheLot(): void
    {
        $two = $this->orderUsing([['S', 2, 40]]);
        $one = $this->orderUsing([['S', 1, 20]]);
        $foreign = $this->orderUsing([['S', 1, 50]]);

        $changed = array_map(fn (Order $order): int => $order->recost(new ItemKey($this->sleeve->id(), 'S'), $this->revision->newCostOf(...)), [$two, $one, $foreign]);

        self::assertSame([1, 1, 0], $changed);
        self::assertSame([[67], [33], [50]], [$this->supplyCosts($two), $this->supplyCosts($one), $this->supplyCosts($foreign)]);
        self::assertSame([67, 33, 50], [$two->suppliesCost()->amount(), $one->suppliesCost()->amount(), $foreign->suppliesCost()->amount()]);
    }

    public function testARefundedOrderKeepsEveryCostAndFigure(): void
    {
        $order = $this->orderOfTwoLines(40, 20);
        $order->refund(new \DateTimeImmutable('2026-07-11'));
        $figures = [$order->costOfGoods()->amount(), $order->profit()->amount(), $order->total()->amount()];

        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-1'), fn () => $order->recost(new ItemKey($this->sticker->id(), null), $this->revision->newCostOf(...)));

        self::assertSame([40, 20], $this->lineCosts($order));
        self::assertSame($figures, [$order->costOfGoods()->amount(), $order->profit()->amount(), $order->total()->amount()]);
    }

    public function testARefundedOrderKeepsItsSupplyCosts(): void
    {
        $order = $this->orderUsing([['S', 2, 40]]);
        $order->refund(new \DateTimeImmutable('2026-07-11'));
        $figures = [$order->suppliesCost()->amount(), $order->profit()->amount(), $order->total()->amount()];

        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-1'), fn () => $order->recost(new ItemKey($this->sleeve->id(), 'S'), $this->revision->newCostOf(...)));

        self::assertSame([40], $this->supplyCosts($order));
        self::assertSame($figures, [$order->suppliesCost()->amount(), $order->profit()->amount(), $order->total()->amount()]);
        self::assertSame(40, $order->suppliesCost()->amount());
    }

    private function orderOfTwoLines(int $firstCost, int $secondCost): Order
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $order = Order::imported('CMD-1', TestWorkspace::get(), new EventReference($event->id(), $event->name(), $event->period()), null, [
            new OrderedItem(SellableItem::unknown('Unknown', Money::cents(1_100)), 1),
        ], new ImportedReceipt('sumup', 'TX1', 'TX1', new \DateTimeImmutable('2026-07-10 15:00'), Money::cents(1_100), Money::zero(), PaymentMethod::Cash, null, [], 'Remise SumUp'), new NoChannelCharges());
        $order->splitLine($order->lines()[0]->id(), [
            (new OrderedItem($this->sticker->sellable(null), 2))->costing(Money::cents($firstCost)),
            (new OrderedItem($this->sticker->sellable(null)->at(Money::cents(300)), 1))->costing(Money::cents($secondCost)),
        ], [], 'Remise SumUp', [], new NoChannelCharges());

        return $order;
    }

    /**
     * @param list<array{string, int, int}> $supplies
     */
    private function orderUsing(array $supplies): Order
    {
        $order = Order::placeOn('CMD-1', $this->channel->id(), $this->channel->workspace(), new \DateTimeImmutable('2026-07-10'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), new NoChannelCharges());
        foreach ($supplies as [$variant, $quantity, $cost]) {
            $order->useSupply($this->sleeve->sellable($variant), $quantity, Money::cents($cost));
        }

        return $order;
    }

    /**
     * @return list<int>
     */
    private function lineCosts(Order $order): array
    {
        return array_map(static fn ($line): int => $line->cost()->amount(), $order->lines());
    }

    /**
     * @return list<int>
     */
    private function supplyCosts(Order $order): array
    {
        return array_map(static fn (OrderSupply $supply): int => $supply->cost()->amount(), $order->supplies());
    }
}
