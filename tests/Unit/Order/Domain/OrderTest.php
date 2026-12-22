<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\Exception\DiscountExceedsSubtotal;
use App\Order\Domain\Exception\EmptyOrder;
use App\Order\Domain\Exception\InvalidOrderQuantity;
use App\Order\Domain\Exception\NegativeShippingCost;
use App\Order\Domain\Exception\OrderAlreadyRefunded;
use App\Order\Domain\Exception\OrderOutsideEvent;
use App\Order\Domain\Exception\OrdersNotMergeable;
use App\Order\Domain\Exception\RefundedOrderLocked;
use App\Order\Domain\Exception\SupplyNotOnChannel;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\ImportedSale;
use App\Order\Domain\NoChannelCharges;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderMerge;
use App\Order\Domain\OrderSupply;
use App\Order\Domain\PaymentMethod;
use App\Order\Domain\Takings;
use App\Product\Domain\Product;
use App\Sales\Domain\ChannelKind;
use App\Sales\Domain\SalesChannel;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Exception\EmptyReference;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Exception\ReferenceTooLong;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\Reference;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\Costs;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderTest extends TestCase
{
    private EventReference $event;
    private Product $sticker;
    private Product $tshirt;
    private Ulid $channel;

    protected function setUp(): void
    {
        $this->channel = new Ulid();
        $this->event = new EventReference(new Ulid(), 'Japan Expo', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $this->sticker = Costs::bought(Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get()), 80);
        $this->tshirt = Costs::bought(Product::create(TestWorkspace::get(), 'TS', 'T-shirt', Money::cents(2_000), TestProductType::get(), TestMoment::get(), ['S', 'M']), 900);
    }

    public function testTotalsAndCostOfGoods(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null), 3),
            new OrderedItem($this->tshirt->sellable('M'), 1),
        ], [new AppliedDiscount('3 stickers pour 10 €', Money::cents(200))]), null, []);

        self::assertSame(3_200, $order->figures()->subtotal()->amount());
        self::assertSame(200, $order->figures()->discountTotal()->amount());
        self::assertSame(3_000, $order->figures()->total()->amount());
        self::assertSame(1_140, $order->figures()->costOfGoods()->amount());
        self::assertSame(4, $order->lineSet()->itemCount());
        self::assertSame(Order::MANUAL, $order->source());
        self::assertSame('CMD-1', $order->reference());
    }

    public function testAManualOrderOnAnOnlineChannelHasNoEventAndKeepsAComment(): void
    {
        $gifts = SalesChannel::open(TestWorkspace::get(), 'Cadeaux', TestMoment::get(), ChannelKind::Direct);
        $order = Order::placeOn('CMD-1', $gifts->id(), $gifts->workspace(), self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), []);
        $order->annotate('  Cadeau pour Léa ');

        self::assertSame([null, $gifts->id(), Order::MANUAL, 400, 'Cadeau pour Léa'], [$order->eventId(), $order->channelId(), $order->source(), $order->figures()->total()->amount(), $order->note()]);

        $order->annotate('');
        self::assertNull($order->note());
    }

    public function testEachLineRecordsItsShareOfTheDiscountsInProportionToItsAmount(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null), 3),
            new OrderedItem($this->tshirt->sellable('M'), 1),
        ], [new AppliedDiscount('3 stickers pour 10 €', Money::cents(200))]), null, []);

        self::assertSame([[75, 1_125], [125, 1_875]], array_map(static fn ($line): array => [$line->discount()->amount(), $line->total()->subtract($line->discount())->amount()], $order->lines()));
    }

    public function testARuleDiscountIsSharedOnlyBetweenTheLinesItCoversAndTheOthersBetweenAllLines(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null), 3),
            new OrderedItem($this->tshirt->sellable('M'), 1),
        ], [
            new AppliedDiscount('3 stickers pour 10 €', Money::cents(200), new Ulid(), covers: [new CoveredUnits($this->sticker->id(), null, 3)]),
            new AppliedDiscount('Geste', Money::cents(320)),
        ]), null, []);

        self::assertSame([320, 200], self::lineDiscounts($order));
        self::assertSame(520, $order->figures()->discountTotal()->amount());
    }

    public function testACoveredDiscountIsSharedByTheCoveredUnitsOfEachLine(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->tshirt->sellable('M'), 3),
            new OrderedItem($this->tshirt->sellable('S'), 1),
            new OrderedItem($this->sticker->sellable(null), 1),
        ], [new AppliedDiscount('2 T-shirts', Money::cents(300), new Ulid(), covers: [new CoveredUnits($this->tshirt->id(), 'M', 1), new CoveredUnits($this->tshirt->id(), 'S', 1)])]), null, []);

        self::assertSame([150, 150, 0], self::lineDiscounts($order));
    }

    public function testADiscountCoveringNoLineLeftIsSharedBetweenAllLines(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null), 3),
            new OrderedItem($this->tshirt->sellable('M'), 1),
        ], [new AppliedDiscount('Ancienne remise', Money::cents(200), new Ulid(), covers: [new CoveredUnits(new Ulid(), null, 1)])]), null, []);

        self::assertSame([75, 125], self::lineDiscounts($order));
    }

    public function testMovedSalesKeepTheDiscountsThatCoveredThem(): void
    {
        $holo = Product::create(TestWorkspace::get(), 'HOLO', 'Holo', Money::cents(400), TestProductType::get(), TestMoment::get());
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null), 3),
            new OrderedItem($this->tshirt->sellable('M'), 1),
        ], [new AppliedDiscount('3 stickers pour 10 €', Money::cents(200), new Ulid(), covers: [new CoveredUnits($this->sticker->id(), null, 3)])]), null, []);

        $order->discounts()->moveSales(new ItemKey($this->sticker->id(), null), $holo->sellable(null));

        self::assertSame([200, 0], self::lineDiscounts($order));
        self::assertEquals([new CoveredUnits($holo->id(), null, 3)], $order->appliedDiscounts()[0]->covers);
    }

    public function testRuleDiscountsRecordedWithoutTheirUnitsAreCoveredAfterwards(): void
    {
        $rule = new Ulid();
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null), 3),
            new OrderedItem($this->tshirt->sellable('M'), 1),
        ], [new AppliedDiscount('3 stickers pour 10 €', Money::cents(200), $rule), new AppliedDiscount('Geste', Money::cents(320))]), null, []);

        $order->discounts()->cover([new AppliedDiscount('3 stickers pour 10 €', Money::cents(150), $rule, covers: [new CoveredUnits($this->sticker->id(), null, 3)])]);

        self::assertSame([320, 200], self::lineDiscounts($order));
        self::assertSame([200, 320], array_map(static fn (AppliedDiscount $discount): int => $discount->amount->amount(), $order->appliedDiscounts()));
    }

    public function testTheRecordedFiguresFollowTheChangesOfTheOrder(): void
    {
        $order = Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [
            new OrderedItem($this->sticker->sellable(null), 2),
            new OrderedItem(SellableItem::unknown('Badge', Money::cents(500)), 1),
        ], new ImportedReceipt('sumup', 'TX1', 'TX1', self::at('2026-07-10 15:00'), Money::cents(1_200), Money::zero(), PaymentMethod::Card, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);
        self::assertSame([1_300, 100, 1_200, 160], [$order->figures()->subtotal()->amount(), $order->figures()->discountTotal()->amount(), $order->figures()->total()->amount(), $order->figures()->costOfGoods()->amount()]);

        $order->lineSet()->identify($order->lines()[1]->id(), $this->tshirt->sellable('S')->at(Money::cents(500)), Money::cents(900));

        self::assertSame(1_060, $order->figures()->costOfGoods()->amount());
        self::assertSame([62, 38], array_map(static fn ($line): int => $line->discount()->amount(), $order->lines()));
    }

    public function testCostsFromStockAreKeptAndMergedPerLine(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            (new OrderedItem($this->sticker->sellable(null), 2))->costing(Money::cents(150)),
            (new OrderedItem($this->sticker->sellable(null), 1))->costing(Money::cents(100)),
        ]), null, []);

        self::assertSame(250, $order->figures()->costOfGoods()->amount());
        self::assertSame(83, $order->lines()[0]->unitCost()->amount());
    }

    public function testMergingAKnownCostIntoAnUnknownCostKeepsTheLineUnknown(): void
    {
        $holo = Product::create(TestWorkspace::get(), 'HOLO', 'Holo', Money::cents(400), TestProductType::get(), TestMoment::get());
        $line = Order::placeOn('CMD-1', new Ulid(), TestWorkspace::get(), new \DateTimeImmutable('2026-07-10'), new Basket([new OrderedItem($holo->sellable(null), 1)]), [])->lines()[0];
        self::assertTrue($line->hasUnknownCost());

        $line->add(Takings::at(new Ulid(), 1), Money::cents(500));

        self::assertTrue($line->hasUnknownCost(), 'one unit still has no known cost');
    }

    public function testMergingAKnownCostLineAndAnUnknownCostLineKeepsTheOrderUnknownWhicheverSideIsKnown(): void
    {
        $holo = Product::create(TestWorkspace::get(), 'HOLO', 'Holo', Money::cents(400), TestProductType::get(), TestMoment::get());
        $unknown = fn (): Order => Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [new OrderedItem($holo->sellable(null), 1)], new ImportedReceipt('sumup', 'TX-U', 'TX-U', self::at('2026-07-10 15:00'), Money::cents(400), Money::zero(), PaymentMethod::Card, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);
        $known = fn (): Order => Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [(new OrderedItem($holo->sellable(null), 1))->costing(Money::cents(500))], new ImportedReceipt('sumup', 'TX-K', 'TX-K', self::at('2026-07-10 15:00'), Money::cents(400), Money::zero(), PaymentMethod::Card, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);

        $intoUnknown = $unknown();
        (new OrderMerge())->absorb($intoUnknown, $known(), new NoChannelCharges());
        $intoKnown = $known();
        (new OrderMerge())->absorb($intoKnown, $unknown(), new NoChannelCharges());

        self::assertSame([2, true, 0], [$intoUnknown->lines()[0]->quantity(), $intoUnknown->lines()[0]->hasUnknownCost(), $intoUnknown->figures()->costOfGoods()->amount()]);
        self::assertSame([2, true, 0], [$intoKnown->lines()[0]->quantity(), $intoKnown->lines()[0]->hasUnknownCost(), $intoKnown->figures()->costOfGoods()->amount()]);
    }

    public function testMovingSalesMergesCostsButOneUnknownCostKeepsTheMergedLineUnknown(): void
    {
        $holo = Product::create(TestWorkspace::get(), 'HOLO', 'Holo', Money::cents(400), TestProductType::get(), TestMoment::get());
        $mini = Product::create(TestWorkspace::get(), 'MINI', 'Mini', Money::cents(400), TestProductType::get(), TestMoment::get());
        $moved = function (bool $miniKnown, bool $holoKnown) use ($holo, $mini): OrderLine {
            $item = static fn (Product $product, bool $known): OrderedItem => $known ? (new OrderedItem($product->sellable(null), 1))->costing(Money::cents(500)) : new OrderedItem($product->sellable(null), 1);
            $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([$item($mini, $miniKnown), $item($holo, $holoKnown)]), null, []);
            $order->discounts()->moveSales(new ItemKey($mini->id(), null), $holo->sellable(null));

            return $order->lines()[0];
        };

        self::assertSame([2, false], [$moved(true, true)->quantity(), $moved(true, true)->hasUnknownCost()]);
        self::assertSame([2, true], [$moved(false, true)->quantity(), $moved(false, true)->hasUnknownCost()]);
        self::assertSame([2, true], [$moved(true, false)->quantity(), $moved(true, false)->hasUnknownCost()]);
        self::assertSame([2, true], [$moved(false, false)->quantity(), $moved(false, false)->hasUnknownCost()]);
    }

    public function testAnEtsyOrderHasNoEventAndItsShippingCountsInTheTotal(): void
    {
        $order = Order::imported('CMD-1', TestWorkspace::get(), null, null, [new OrderedItem($this->sticker->sellable(null)->at(Money::cents(450)), 2)], new ImportedReceipt('etsy', '310', 'ETSY-310', self::at('2026-10-02 09:00'), Money::cents(800), Money::cents(290), PaymentMethod::Card, null, [], 'Remise Etsy', CostLabel::of('Frais')), []);

        self::assertNull($order->eventId());
        self::assertSame('etsy', $order->source());
        self::assertSame([['310', 'ETSY-310']], array_map(static fn (ImportedSale $sale): array => [$sale->externalId(), $sale->reference()], $order->importedSet()->items()));
        self::assertSame('CMD-1', $order->reference());
        self::assertEquals([new AppliedDiscount('Remise Etsy', Money::cents(100))], $order->appliedDiscounts());
        self::assertSame([900, 100, 290, 1_090], [$order->figures()->subtotal()->amount(), $order->figures()->discountTotal()->amount(), $order->billing()->shipping()->amount(), $order->figures()->total()->amount()]);
    }

    public function testAMarketChannelOnlyTakesOrdersPlacedAtAnEvent(): void
    {
        $items = [new OrderedItem($this->sticker->sellable(null), 1)];
        $markets = SalesChannel::main(TestWorkspace::get(), 'Marchés', TestMoment::get());
        $etsy = SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get(), ChannelKind::Online, 'etsy');

        self::assertSame($markets->id(), Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket($items), $markets->id(), [])->channelId());
        self::assertSame($etsy->id(), Order::imported('CMD-2', TestWorkspace::get(), null, $etsy->id(), $items, new ImportedReceipt('etsy', '311', 'ETSY-311', self::at('2026-10-02 09:00'), Money::cents(400), Money::zero(), PaymentMethod::Card, null, [], 'Remise Etsy', CostLabel::of('Frais')), [])->channelId());

        self::assertSame($markets->id(), Order::imported('CMD-3', TestWorkspace::get(), null, $markets->id(), $items, new ImportedReceipt('etsy', '312', 'ETSY-312', self::at('2026-10-02 09:00'), Money::cents(400), Money::zero(), PaymentMethod::Card, null, [], 'Remise Etsy', CostLabel::of('Frais')), [])->channelId());
    }

    public function testSameProductVariantTupleIsMerged(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->tshirt->sellable('M'), 1),
            new OrderedItem($this->tshirt->sellable('S'), 1),
            new OrderedItem($this->tshirt->sellable('M'), 2),
        ]), null, []);

        self::assertCount(2, $order->lines());
        self::assertSame(3, $order->lines()[0]->quantity());
        self::assertSame('T-shirt — M', $order->lines()[0]->label());
    }

    public function testPricesAreSnapshots(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);

        $this->sticker->prices()->reprice(Money::cents(500), TestMoment::get());
        $this->sticker->bought(Money::cents(100));

        self::assertSame(400, $order->figures()->total()->amount());
        self::assertSame(80, $order->figures()->costOfGoods()->amount());
    }

    public function testDateMustBeWithinEvent(): void
    {
        $this->expectException(OrderOutsideEvent::class);

        Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-13 10:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);
    }

    public function testFirstDayOfEventIsIncluded(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-09 00:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);

        self::assertSame(400, $order->figures()->total()->amount());
    }

    public function testLastDayOfEventIsIncluded(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-12 23:59'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);

        self::assertSame(400, $order->figures()->total()->amount());
    }

    public function testOrderNeedsAtLeastOneItem(): void
    {
        $this->expectException(EmptyOrder::class);

        Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([]), null, []);
    }

    public function testQuantityMustBePositive(): void
    {
        $this->expectException(InvalidOrderQuantity::class);

        Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 0)]), null, []);
    }

    public function testDiscountsCannotExceedSubtotal(): void
    {
        $this->expectException(DiscountExceedsSubtotal::class);

        Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)], [new AppliedDiscount('Trop', Money::cents(500))]), null, []);
    }

    public function testAnImportedOrderKeepsItsExternalIdAndTheGapAsTheServiceDiscount(): void
    {
        $order = $this->imported('TX123', 3, 1_000);

        self::assertSame([['sumup', 'TX123', 'TX123']], array_map(static fn (ImportedSale $sale): array => [$sale->source(), $sale->externalId(), $sale->reference()], $order->importedSet()->items()));
        self::assertSame('sumup', $order->source());
        self::assertEquals([new AppliedDiscount('Remise SumUp', Money::cents(200))], $order->appliedDiscounts());
        self::assertSame(1_000, $order->figures()->total()->amount());
    }

    public function testAnImportedOrderKeepsTheMatchingRuleDiscountDespiteRounding(): void
    {
        $rule = new AppliedDiscount('3 stickers pour 10 €', Money::cents(200), new Ulid());

        $exact = $this->imported('TX125', 3, 1_000, [$rule]);
        $rounded = $this->imported('TX126', 3, 1_002, [$rule]);

        self::assertEquals([$rule], $exact->appliedDiscounts());
        self::assertEquals([$rule], $rounded->appliedDiscounts());
        self::assertSame(1_200, $rounded->figures()->subtotal()->amount());
        self::assertSame(1_000, $rounded->figures()->total()->amount());
    }

    public function testAnImportedOrderFallsBackToTheServiceDiscountWhenNoRuleMatches(): void
    {
        $rule = new AppliedDiscount('3 stickers pour 10 €', Money::cents(200), new Ulid());

        self::assertEquals([new AppliedDiscount('Remise SumUp', Money::cents(197))], $this->imported('TX127', 3, 1_003, [$rule])->appliedDiscounts());
    }

    public function testAnImportedOrderChargedAboveItsLinesKeepsTheSurplus(): void
    {
        $order = $this->imported('TX128', 3, 1_500, [new AppliedDiscount('3 stickers pour 10 €', Money::cents(200), new Ulid())]);

        self::assertSame(1_500, $order->figures()->total()->amount());
        self::assertSame(1_200, $order->figures()->subtotal()->amount());
        self::assertEquals([new AppliedDiscount('Remise SumUp', Money::cents(-300))], $order->appliedDiscounts());
    }

    public function testTheSurplusOfAnImportedOrderIsSharedBetweenItsLinesToTheCent(): void
    {
        $order = Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [
            new OrderedItem($this->sticker->sellable(null), 1),
            new OrderedItem($this->tshirt->sellable('M'), 2),
        ], new ImportedReceipt('sumup', 'TX129', 'TX129', self::at('2026-07-10 15:00'), Money::cents(5_000), Money::zero(), null, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);

        self::assertSame(5_000, $order->figures()->total()->amount());
        self::assertSame(5_000, array_sum(array_map(static fn (OrderLine $line): int => $line->total()->subtract($line->discount())->amount(), $order->lines())));
    }

    public function testAnImportedOrderWithoutDiscount(): void
    {
        $order = Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [new OrderedItem($this->sticker->sellable(null), 1)], new ImportedReceipt('sumup', 'TX124', 'TX124', self::at('2026-07-10 15:00'), Money::cents(400), Money::zero(), PaymentMethod::Cash, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);

        self::assertSame([], $order->appliedDiscounts());
        self::assertSame(PaymentMethod::Cash, $order->paymentMethod());
    }

    public function testAnImportedOrderCannotHaveNegativeShipping(): void
    {
        $this->expectException(NegativeShippingCost::class);

        Order::imported('CMD-1', TestWorkspace::get(), null, null, [new OrderedItem($this->sticker->sellable(null), 1)], new ImportedReceipt('etsy', '311', 'ETSY-311', self::at('2026-10-02 09:00'), Money::cents(400), Money::cents(-1), PaymentMethod::Card, null, [], 'Remise Etsy', CostLabel::of('Frais')), []);
    }

    public function testTwoSalesOfOneCustomerAreMergedIntoOneOrder(): void
    {
        $card = Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [
            (new OrderedItem($this->sticker->sellable(null), 2))->costing(Money::cents(160)),
            (new OrderedItem($this->tshirt->sellable('M'), 1))->costing(Money::cents(900)),
        ], new ImportedReceipt('sumup', 'TX-CARD', 'TX-CARD', self::at('2026-07-10 15:02'), Money::cents(2_700), Money::zero(), PaymentMethod::Card, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);
        $cash = Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [
            (new OrderedItem($this->sticker->sellable(null), 1))->costing(Money::cents(80)),
        ], new ImportedReceipt('sumup', 'TX-CASH', 'TX-CASH', self::at('2026-07-10 15:00'), Money::cents(300), Money::zero(), PaymentMethod::Cash, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);

        (new OrderMerge())->absorb($card, $cash, new NoChannelCharges());

        self::assertSame([['Sticker', 3, 240], ['T-shirt — M', 1, 900]], array_map(static fn ($line): array => [$line->label(), $line->quantity(), $line->cost()->amount()], $card->lines()));
        self::assertSame([3_200, 200, 3_000], [$card->figures()->subtotal()->amount(), $card->figures()->discountTotal()->amount(), $card->figures()->total()->amount()]);
        self::assertCount(2, $card->appliedDiscounts());
        self::assertSame(['TX-CARD', 'TX-CASH'], array_map(static fn (ImportedSale $sale): string => $sale->reference(), $card->importedSet()->items()));
        self::assertSame(PaymentMethod::Mixed, $card->paymentMethod());
        self::assertEquals(self::at('2026-07-10 15:00'), $card->placedAt());
        self::assertSame([], $cash->importedSet()->items());
    }

    public function testItsReferenceIsTrimmedRequiredAndShort(): void
    {
        $order = $this->imported('TX1', 1, 400);

        $order->changeReference(Reference::of(' CMD-9 '));
        self::assertSame('CMD-9', $order->reference());
        DomainExceptions::assertThrown(new EmptyReference(), fn () => Order::place(' ', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []));
        DomainExceptions::assertThrown(new ReferenceTooLong(64), fn () => $this->imported('TX1', 1, 400)->changeReference(Reference::of(str_repeat('A', 65))));
    }

    public function testTheFeesOfAnOrderAreKnownOnceTheServiceReportedThemForEachOfItsSales(): void
    {
        $order = $this->imported('TX1', 1, 400);
        (new OrderMerge())->absorb($order, $this->imported('TX2', 1, 400), new NoChannelCharges());

        self::assertNull($order->importedSet()->fees());

        $order->settleSaleFee('sumup', 'TX1', Money::cents(7), CostLabel::of('Frais'));
        $order->settleSaleFee('etsy', 'TX2', Money::cents(5), CostLabel::of('Frais'));
        self::assertNull($order->importedSet()->fees(), 'a fee is settled on the sale of its own service');

        $order->settleSaleFee('sumup', 'TX2', Money::cents(5), CostLabel::of('Frais'));
        self::assertSame(12, $order->importedSet()->fees()?->amount());
        self::assertSame([7, 5], array_map(static fn (ImportedSale $sale): ?int => $sale->fee()?->amount(), $order->importedSet()->items()));
    }

    public function testAManualOrderHasNoReportedFeesAndAFeeIsNeverNegative(): void
    {
        self::assertNull(Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, [])->importedSet()->fees());
        DomainExceptions::assertThrown(new NegativeAmount('payment_fee'), fn () => $this->imported('TX1', 1, 400)->settleSaleFee('sumup', 'TX1', Money::cents(-1), CostLabel::of('Frais')));
    }

    public function testOrdersOfDifferentEventsOrSourcesAreNotMerged(): void
    {
        $other = new EventReference(new Ulid(), 'Salon', DateRange::fromDates(new \DateTimeImmutable('2026-08-01'), new \DateTimeImmutable('2026-08-01')));
        $manual = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);

        DomainExceptions::assertThrown(new OrdersNotMergeable('different_source'), fn () => (new OrderMerge())->absorb($this->imported('TX1', 1, 400), $manual, new NoChannelCharges()));
        DomainExceptions::assertThrown(new OrdersNotMergeable('different_source'), fn () => (new OrderMerge())->absorb($manual, $this->imported('TX1', 1, 400), new NoChannelCharges()));
        DomainExceptions::assertThrown(new OrdersNotMergeable('different_event'), fn () => (new OrderMerge())->absorb(Order::place('CMD-1', TestWorkspace::get(), $other, self::at('2026-08-01 10:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []), $manual, new NoChannelCharges()));
        DomainExceptions::assertThrown(new OrdersNotMergeable('same_order'), static fn () => (new OrderMerge())->absorb($manual, $manual, new NoChannelCharges()));
    }

    public function testOrdersOfTheSameEventIdMergeEvenWhenBuiltFromDifferentReferences(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);
        $again = new EventReference($this->event->id, 'Japan Expo', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $other = Order::place('CMD-2', TestWorkspace::get(), $again, self::at('2026-07-10 15:05'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);

        self::assertTrue((new OrderMerge())->canAbsorb($order, $other));
    }

    public function testOrdersWithoutAnEventMergeTogether(): void
    {
        $order = $this->withoutEvent('CMD-1', '2026-10-02 09:00');

        self::assertTrue((new OrderMerge())->canAbsorb($order, $this->withoutEvent('CMD-2', '2026-10-02 09:05')));
    }

    public function testAnOrderWithAnEventAndOneWithoutAreNeverMergeable(): void
    {
        $withEvent = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);
        $withoutEvent = $this->withoutEvent('CMD-2', '2026-07-10 15:05');

        DomainExceptions::assertThrown(new OrdersNotMergeable('different_event'), fn () => (new OrderMerge())->absorb($withEvent, $withoutEvent, new NoChannelCharges()));
        DomainExceptions::assertThrown(new OrdersNotMergeable('different_event'), fn () => (new OrderMerge())->absorb($withoutEvent, $withEvent, new NoChannelCharges()));
    }

    public function testOrdersOfDifferentChannelsAreNotMerged(): void
    {
        $first = $this->withoutEvent('CMD-1', '2026-10-02 09:00', new Ulid());
        $second = $this->withoutEvent('CMD-2', '2026-10-02 09:05', new Ulid());
        $unassigned = Order::place('CMD-3', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);
        $onChannel = Order::place('CMD-4', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:05'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), new Ulid(), []);

        DomainExceptions::assertThrown(new OrdersNotMergeable('different_channel'), fn () => (new OrderMerge())->absorb($first, $second, new NoChannelCharges()));
        DomainExceptions::assertThrown(new OrdersNotMergeable('different_channel'), fn () => (new OrderMerge())->absorb($second, $first, new NoChannelCharges()));
        DomainExceptions::assertThrown(new OrdersNotMergeable('different_channel'), fn () => (new OrderMerge())->absorb($unassigned, $onChannel, new NoChannelCharges()));
        DomainExceptions::assertThrown(new OrdersNotMergeable('different_channel'), fn () => (new OrderMerge())->absorb($onChannel, $unassigned, new NoChannelCharges()));
    }

    public function testAnOrderCanAbsorbAnotherUnrefundedOrderOfItsEventAndSource(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);
        $sameEvent = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:05'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);
        $refunded = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:10'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);
        $refunded->refund(self::at('2026-07-20 10:00'));

        self::assertTrue((new OrderMerge())->canAbsorb($order, $sameEvent));
        self::assertFalse((new OrderMerge())->canAbsorb($order, $order));
        self::assertFalse((new OrderMerge())->canAbsorb($order, $refunded));
        self::assertFalse((new OrderMerge())->canAbsorb($order, $this->imported('TX1', 1, 400)));
    }

    public function testAnOrderIsTickedOffOnceCheckedAndCanBeUnticked(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), null, []);
        self::assertNull($order->lifecycle()->checkedAt());

        $order->lifecycle()->check(self::at('2026-07-13 09:00'));
        $order->lifecycle()->check(self::at('2026-07-14 09:00'));
        self::assertEquals(self::at('2026-07-13 09:00'), $order->lifecycle()->checkedAt());

        $order->lifecycle()->uncheck();
        self::assertNull($order->lifecycle()->checkedAt());
    }

    public function testARefundedOrderIsRefundedOnceAndCannotBeChangedAnymore(): void
    {
        $order = $this->imported('TX1', 1, 400);
        $line = $order->lines()[0];

        $order->refund(self::at('2026-07-20 10:00'));

        self::assertTrue($order->lifecycle()->isRefunded());
        self::assertEquals(self::at('2026-07-20 10:00'), $order->lifecycle()->refundedAt());
        DomainExceptions::assertThrown(new OrderAlreadyRefunded($order->reference()), static fn () => $order->refund(self::at('2026-07-21 10:00')));
        DomainExceptions::assertThrown(new OrdersNotMergeable('refunded'), fn () => (new OrderMerge())->absorb($this->imported('TX2', 1, 400), $order, new NoChannelCharges()));
        DomainExceptions::assertThrown(new RefundedOrderLocked($order->reference()), static fn () => $order->lineSet()->toIdentify($line->id()));
    }

    public function testACancelledOrderLeavesTheTurnoverLikeARefundButStaysKnownAsCancelled(): void
    {
        $order = $this->imported('TX1', 1, 400);

        $order->cancel(self::at('2026-07-20 10:00'));

        self::assertSame([true, true], [$order->lifecycle()->isRefunded(), $order->lifecycle()->isCancelled()]);
        self::assertEquals(self::at('2026-07-20 10:00'), $order->lifecycle()->refundedAt());
        self::assertFalse($this->imported('TX2', 1, 400)->lifecycle()->isCancelled());
    }

    public function testTakingInAnOrderKeepsItsLinesAndTheFeeLabelOfTheOneReceivingIt(): void
    {
        $order = $this->imported('TX1', 1, 400);
        $order->settleSaleFee('sumup', 'TX1', Money::cents(7), CostLabel::of('Frais'));
        $other = Order::place('CMD-2', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:05'), new Basket([
            new OrderedItem($this->tshirt->sellable('M'), 1),
            new OrderedItem($this->sticker->sellable(null), 1),
        ]), null, []);
        $otherLines = array_map(static fn (OrderLine $line): string => (string) $line->id(), $other->lines());

        $order->takeIn($other, []);

        self::assertSame([['Sticker', 2], ['T-shirt — M', 1]], array_map(static fn (OrderLine $line): array => [$line->label(), $line->quantity()], $order->lines()));
        self::assertSame($otherLines, array_map(static fn (OrderLine $line): string => (string) $line->id(), $other->lines()));
        self::assertSame(7, $order->figures()->channelCosts()->amount());
    }

    public function testASupplyIsUsedAndReturnedOnAnOpenOrderAndRecordedInItsFigures(): void
    {
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestProductType::get(), TestMoment::get());
        $sleeve = Product::supply(TestWorkspace::get(), 'SLV', 'Pochette', TestProductType::get(), TestMoment::get());
        $order = $this->imported('TX1', 1, 400);

        $order->supplySet()->add($flyer->sellable(null), 2, Money::cents(30));
        $order->supplySet()->add($sleeve->sellable(null), 1, Money::cents(20));
        self::assertSame(50, $order->figures()->suppliesCost()->amount());

        $order->supplySet()->remove($order->supplySet()->items()[0]->id());

        self::assertSame(20, $order->figures()->suppliesCost()->amount());
        self::assertSame(['Pochette'], array_map(static fn (OrderSupply $supply): string => $supply->label(), $order->supplySet()->items()));
        self::assertSame($sleeve->id()->toRfc4122(), $order->supplySet()->items()[0]->productId()->toRfc4122());
        self::assertSame([$order->supplySet()->items()[0]], $order->supplySet()->items());
    }

    public function testASupplyCannotBeUsedOnARefundedOrderNorWithoutAProduct(): void
    {
        $flyer = Product::supply(TestWorkspace::get(), 'FLY', 'Flyer', TestProductType::get(), TestMoment::get());
        $order = $this->imported('TX1', 1, 400);

        DomainExceptions::assertThrown(new SupplyNotOnChannel('Mystery', 'CMD-1'), static fn () => $order->supplySet()->add(SellableItem::unknown('Mystery', Money::zero()), 1, Money::zero()));

        $order->refund(self::at('2026-07-20 10:00'));

        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-1'), static fn () => $order->supplySet()->add($flyer->sellable(null), 1, Money::cents(10)));
        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-1'), static fn () => $order->supplySet()->remove(new Ulid()));
    }

    public function testCoveringDiscountsTellsWhetherAnythingChanged(): void
    {
        $rule = new Ulid();
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null), 3),
        ], [new AppliedDiscount('3 stickers pour 10 €', Money::cents(200), $rule)]), null, []);
        $calculated = [new AppliedDiscount('3 stickers pour 10 €', Money::cents(200), $rule, covers: [new CoveredUnits($this->sticker->id(), null, 3)])];

        self::assertTrue($order->discounts()->cover($calculated));
        self::assertFalse($order->discounts()->cover($calculated));
    }

    public function testALineOfAnUnknownProductTakesTheChosenProductAndItsCost(): void
    {
        $order = Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [
            new OrderedItem(SellableItem::unknown('Badge', Money::cents(500)), 1),
            new OrderedItem(SellableItem::unknown('Pin', Money::cents(300)), 1),
        ], new ImportedReceipt('sumup', 'TX1', 'TX1', self::at('2026-07-10 15:00'), Money::cents(800), Money::zero(), PaymentMethod::Card, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);
        [$badge, $pin] = $order->lines();

        $badge->identify($this->sticker->sellable(null), Money::cents(80));
        $pin->identify($this->sticker->sellable(null), null);

        self::assertSame([$this->sticker->id()->toRfc4122(), 80, false], [$badge->productId()?->toRfc4122(), $badge->cost()->amount(), $badge->hasUnknownCost()]);
        self::assertTrue($pin->hasUnknownCost());
        self::assertSame(1, $order->lineSet()->unknownCosts());
    }

    public function testAnUnknownLineCannotBeLookedUp(): void
    {
        $order = $this->imported('TX1', 1, 400);
        $unknown = new Ulid();

        DomainExceptions::assertThrown(new NotFound('order_line', (string) $unknown), static fn () => $order->lineSet()->toIdentify($unknown));
    }

    public function testEverySaleMovedOntoAnotherProductFollowsIt(): void
    {
        $holo = Product::create(TestWorkspace::get(), 'HOLO', 'Holo', Money::cents(400), TestProductType::get(), TestMoment::get());
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null), 1),
            new OrderedItem($this->sticker->sellable(null)->at(Money::cents(300)), 1),
        ]), null, []);

        $order->discounts()->moveSales(new ItemKey($this->sticker->id(), null), $holo->sellable(null));

        self::assertSame([['Holo', 400], ['Holo', 300]], array_map(static fn (OrderLine $line): array => [$line->label(), $line->unitPrice()->amount()], $order->lines()));
    }

    public function testRaisingThePricesOfAnItemRecordsTheRaiseAsADiscountAndKeepsTheTotal(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null)->at(Money::cents(300)), 1),
        ]), null, []);

        $order->discounts()->raisePrices(new ItemKey($this->sticker->id(), null), Money::cents(400), 'Remise SumUp');

        self::assertSame([400, 100, 300], [$order->figures()->subtotal()->amount(), $order->figures()->discountTotal()->amount(), $order->figures()->total()->amount()]);
    }

    public function testMovingSalesOntoAnItemAlreadyOrderedRecordsTheDiscountOnTheMergedLine(): void
    {
        $holo = Product::create(TestWorkspace::get(), 'HOLO', 'Holo', Money::cents(400), TestProductType::get(), TestMoment::get());
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem($this->sticker->sellable(null), 3),
            new OrderedItem($holo->sellable(null), 1),
        ], [new AppliedDiscount('3 stickers pour 10 €', Money::cents(200), new Ulid(), covers: [new CoveredUnits($this->sticker->id(), null, 3)])]), null, []);

        $order->discounts()->moveSales(new ItemKey($this->sticker->id(), null), $holo->sellable(null));

        self::assertSame([200], self::lineDiscounts($order));
    }

    /**
     * @param list<AppliedDiscount> $rules
     */
    private function imported(string $code, int $stickers, int $charged, array $rules = []): Order
    {
        return Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [new OrderedItem($this->sticker->sellable(null), $stickers)], new ImportedReceipt('sumup', $code, $code, self::at('2026-07-10 15:00'), Money::cents($charged), Money::zero(), null, null, $rules, 'Remise SumUp', CostLabel::of('Frais')), []);
    }

    private function withoutEvent(string $reference, string $localTime, ?Ulid $channel = null): Order
    {
        return Order::placeOn($reference, $channel ?? $this->channel, TestWorkspace::get(), self::at($localTime), new Basket([new OrderedItem($this->sticker->sellable(null), 1)]), []);
    }

    private static function at(string $localTime): \DateTimeImmutable
    {
        return new \DateTimeImmutable($localTime, new \DateTimeZone('Europe/Paris'));
    }

    public function testMovedSalesKeepTheirPricesAndMergeWithTheSameItemAtTheSamePrices(): void
    {
        $tee = Costs::bought(Product::create(TestWorkspace::get(), 'TEE', 'Tee', Money::cents(2_000), TestProductType::get(), TestMoment::get(), ['M']), 900);
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, new \DateTimeImmutable('2026-07-10 12:00'), new Basket([
            new OrderedItem($this->tshirt->sellable('M'), 1),
            new OrderedItem($tee->sellable('M'), 2),
            new OrderedItem($this->tshirt->sellable('S'), 1),
        ]), null, []);

        $order->discounts()->moveSales(new ItemKey($this->tshirt->id(), 'M'), $tee->sellable('M'));

        self::assertEqualsCanonicalizing(['Tee — M' => 3, 'T-shirt — S' => 1], array_combine(
            array_map(static fn ($line): string => $line->label(), $order->lines()),
            array_map(static fn ($line): int => $line->quantity(), $order->lines()),
        ));
        self::assertSame(8_000, $order->figures()->total()->amount());
    }

    public function testMovedSalesAtAnotherPriceStayOnTheirOwnLine(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, new \DateTimeImmutable('2026-07-10 12:00'), new Basket([new OrderedItem($this->sticker->sellable(null), 2)]), null, []);
        $cheaper = Costs::bought(Product::create(TestWorkspace::get(), 'MUG', 'Mug', Money::cents(300), TestProductType::get(), TestMoment::get()), 80);
        $order2 = Order::place('CMD-1', TestWorkspace::get(), $this->event, new \DateTimeImmutable('2026-07-10 12:00'), new Basket([new OrderedItem($cheaper->sellable(null), 1), new OrderedItem($this->sticker->sellable(null), 1)]), null, []);

        $order->discounts()->moveSales(new ItemKey($this->sticker->id(), null), $cheaper->sellable(null));
        $order2->discounts()->moveSales(new ItemKey($this->sticker->id(), null), $cheaper->sellable(null));

        self::assertSame(['Mug'], array_map(static fn ($line): string => $line->label(), $order->lines()));
        self::assertSame(800, $order->figures()->total()->amount());
        self::assertCount(2, $order2->lines());
    }

    public function testImportedSalesMovedOntoAProductTakeItsPriceAndCostWhileTheChargedTotalStays(): void
    {
        $created = Product::create(TestWorkspace::get(), 'BOB', 'Bobcat', Money::cents(250), TestProductType::get(), TestMoment::get());
        $print = Product::create(TestWorkspace::get(), 'PRI', 'Print Bobcat', Money::cents(300), TestProductType::get(), TestMoment::get());
        $order = Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [new OrderedItem($created->sellable(null), 2)], new ImportedReceipt('sumup', 'TX1', 'TX1', self::at('2026-07-10 15:00'), Money::cents(450), Money::zero(), PaymentMethod::Card, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);

        $order->lineSet()->fillMissingCosts(new ItemKey($created->id(), null), Money::cents(80));
        $order->discounts()->raisePrices(new ItemKey($created->id(), null), $print->sellable(null)->sellingPrice, 'Remise SumUp');
        $order->discounts()->moveSales(new ItemKey($created->id(), null), $print->sellable(null));

        self::assertSame([600, 160], [$order->lines()[0]->total()->amount(), $order->figures()->costOfGoods()->amount()]);
        self::assertEquals([new AppliedDiscount('Remise SumUp', Money::cents(150))], $order->appliedDiscounts());
        self::assertSame(450, $order->figures()->total()->amount());
    }

    public function testALineWhoseCostIsKnownToBeZeroIsNotUnknownAndKeepsIt(): void
    {
        $created = Product::create(TestWorkspace::get(), 'BOB', 'Bobcat', Money::cents(250), TestProductType::get(), TestMoment::get());
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem(SellableItem::unknown('Produit inconnu', Money::cents(1_000)), 1),
            new OrderedItem($created->sellable(null), 1),
        ]), null, []);

        $order->lineSet()->identify($order->lines()[0]->id(), $created->sellable(null)->at(Money::cents(1_000)), Money::zero());

        $filled = $order->lineSet()->fillMissingCosts(new ItemKey($created->id(), null), Money::cents(80));

        self::assertSame([1, 0, 80], [$filled, $order->lineSet()->unknownCosts(), $order->figures()->costOfGoods()->amount()]);
        self::assertSame([0, 80], array_map(static fn ($line): int => $line->cost()->amount(), $order->lines()));
    }

    public function testMergingTwoLinesWithAnUnknownCostKeepsTheCostUnknown(): void
    {
        $free = Product::create(TestWorkspace::get(), 'FRE', 'Free', Money::cents(250), TestProductType::get(), TestMoment::get());
        $receipt = static fn (string $code): ImportedReceipt => new ImportedReceipt('sumup', $code, $code, self::at('2026-07-10 15:00'), Money::cents(250), Money::zero(), null, null, [], 'Remise SumUp', CostLabel::of('Frais'));
        $first = Order::imported('CMD-1', TestWorkspace::get(), $this->event, null, [new OrderedItem($free->sellable(null), 1)], $receipt('TX1'), []);
        $second = Order::imported('CMD-2', TestWorkspace::get(), $this->event, null, [new OrderedItem($free->sellable(null), 1)], $receipt('TX2'), []);

        (new OrderMerge())->absorb($first, $second, new NoChannelCharges());

        self::assertSame([2, 1, 0], [$first->lines()[0]->quantity(), $first->lineSet()->unknownCosts(), $first->figures()->costOfGoods()->amount()]);
    }

    public function testAmountsWithoutProductStayOnTheirOwnLines(): void
    {
        $order = Order::place('CMD-1', TestWorkspace::get(), $this->event, self::at('2026-07-10 15:00'), new Basket([
            new OrderedItem(SellableItem::unknown('Produit inconnu', Money::cents(1_000)), 1),
            new OrderedItem(SellableItem::unknown('Produit inconnu', Money::cents(200)), 1),
        ]), null, []);

        self::assertSame([[true, 1_000], [true, 200]], array_map(static fn ($line): array => [$line->sellsUnknownProduct(), $line->total()->amount()], $order->lines()));
        self::assertTrue($order->figures()->costOfGoods()->isZero());
    }

    /**
     * @return list<int>
     */
    private static function lineDiscounts(Order $order): array
    {
        return array_map(static fn ($line): int => $line->discount()->amount(), $order->lines());
    }
}
