<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Event\Domain\Event;
use App\Order\Domain\EventReference;
use App\Order\Domain\Exception\EmptyOrder;
use App\Order\Domain\Exception\LineAlreadyIdentified;
use App\Order\Domain\Exception\RefundedOrderLocked;
use App\Order\Domain\Exception\SplitWorthLessThanLine;
use App\Order\Domain\Exception\UnknownProductChosen;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Order\Domain\PaymentMethod;
use App\Product\Domain\Product;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderSplitLineTest extends TestCase
{
    private Event $event;
    private Product $print;
    private Product $keychain;

    protected function setUp(): void
    {
        $this->event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $this->print = Product::create(TestWorkspace::get(), 'PRT', 'Print', Money::cents(400), TestProductType::get(), TestMoment::get());
        $this->keychain = Product::create(TestWorkspace::get(), 'KEY', 'Keychain', Money::cents(1_000), TestProductType::get(), TestMoment::get());
    }

    public function testAnAmountTypedOnTheTerminalIsSplitIntoProductsAndTheServiceDiscountKeepsWhatWasPaid(): void
    {
        $order = $this->typedAmount(1_000, [(new OrderedItem($this->print->sellable(null), 1))->costing(Money::zero())], 1_200);

        $order->discounts()->splitLine($this->unknownLine($order)->id(), [
            (new OrderedItem($this->print->sellable(null), 1))->costing(Money::cents(100)),
            (new OrderedItem($this->keychain->sellable(null), 1))->costing(Money::cents(300)),
        ], [], 'Remise SumUp', []);

        self::assertSame([['Print', 2, 100], ['Keychain', 1, 300]], array_map(static fn (OrderLine $line): array => [$line->label(), $line->quantity(), $line->cost()->amount()], $order->lines()));
        self::assertEquals([new AppliedDiscount('Remise SumUp', Money::cents(600))], $order->appliedDiscounts());
        self::assertSame([1_800, 600, 1_200], [$order->figures()->subtotal()->amount(), $order->figures()->discountTotal()->amount(), $order->figures()->total()->amount()]);
    }

    public function testTheCatalogueDiscountsAreKeptWhenTheyExplainTheGap(): void
    {
        $order = $this->typedAmount(1_000);
        $lot = new AppliedDiscount('Print et porte-clés', Money::cents(399), new Ulid());

        $order->discounts()->splitLine($this->unknownLine($order)->id(), [new OrderedItem($this->print->sellable(null), 1), new OrderedItem($this->keychain->sellable(null), 1)], [$lot], 'Remise SumUp', []);

        self::assertEquals([$lot], $order->appliedDiscounts());
        self::assertSame(1_001, $order->figures()->total()->amount());
    }

    public function testOnlyAnUnknownLineOfAnOpenOrderIsSplitIntoProductsWorthAtLeastWhatWasPaid(): void
    {
        $order = $this->typedAmount(1_000, [new OrderedItem($this->print->sellable(null), 1)], 1_400);
        $lineId = $this->unknownLine($order)->id();
        $known = $order->lines()[0];

        DomainExceptions::assertThrown(new SplitWorthLessThanLine('Unknown', Money::cents(400), Money::cents(1_000)), fn () => $order->discounts()->splitLine($lineId, [new OrderedItem($this->print->sellable(null), 1)], [], 'Remise SumUp', []));
        DomainExceptions::assertThrown(new LineAlreadyIdentified('Print'), fn () => $order->discounts()->splitLine($known->id(), [new OrderedItem($this->keychain->sellable(null), 1)], [], 'Remise SumUp', []));

        DomainExceptions::assertThrown(new EmptyOrder(), fn () => $order->discounts()->splitLine($lineId, [], [], 'Remise SumUp', []));
        DomainExceptions::assertThrown(new UnknownProductChosen(), fn () => $order->discounts()->splitLine($lineId, [new OrderedItem(SellableItem::unknown('Other', Money::cents(1_000)), 1)], [], 'Remise SumUp', []));

        $order->refund(new \DateTimeImmutable('2026-07-11'));
        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-1'), fn () => $order->discounts()->splitLine($lineId, [new OrderedItem($this->keychain->sellable(null), 1)], [], 'Remise SumUp', []));
    }

    public function testAmountsTypedForOneBasketAreSplitTogether(): void
    {
        $sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(300), TestProductType::get(), TestMoment::get());
        $order = $this->typedAmount(400, [new OrderedItem(SellableItem::unknown('Unknown', Money::cents(400)), 1)], 800);
        [$first, $second] = array_map(static fn (OrderLine $line): Ulid => $line->id(), $order->lines());

        DomainExceptions::assertThrown(new SplitWorthLessThanLine('Unknown', Money::cents(600), Money::cents(800)), fn () => $order->discounts()->splitLine($first, [new OrderedItem($sticker->sellable(null), 2)], [], 'Remise SumUp', [$second]));
        $order->discounts()->splitLine($first, [new OrderedItem($sticker->sellable(null), 3)], [], 'Remise SumUp', [$second, $first]);

        self::assertSame([['Sticker', 3, 300]], array_map(static fn (OrderLine $line): array => [$line->label(), $line->quantity(), $line->unitPrice()->amount()], $order->lines()));
        self::assertEquals([new AppliedDiscount('Remise SumUp', Money::cents(100))], $order->appliedDiscounts());
        self::assertSame(800, $order->figures()->total()->amount());
    }

    public function testALineOutsideTheCatalogueCanStillBeSplitIntoProducts(): void
    {
        $order = $this->typedAmount(1_000);
        $mug = $this->unknownLine($order);
        $order->lineSet()->markOutsideCatalogue($mug->id());

        $order->discounts()->splitLine($mug->id(), [new OrderedItem($this->keychain->sellable(null), 1)], [], 'Remise SumUp', []);

        self::assertSame([['Keychain', false]], array_map(static fn (OrderLine $line): array => [$line->label(), $line->isOutsideCatalogue()], $order->lines()));
    }

    public function testOnlyUnknownLinesAreSplitTogether(): void
    {
        $order = $this->typedAmount(1_000, [new OrderedItem($this->print->sellable(null), 1)], 1_400);
        $known = $order->lines()[0];

        DomainExceptions::assertThrown(new LineAlreadyIdentified('Print'), fn () => $order->discounts()->splitLine($this->unknownLine($order)->id(), [new OrderedItem($this->keychain->sellable(null), 2)], [], 'Remise SumUp', [$known->id()]));
    }

    /**
     * @param list<OrderedItem> $others
     */
    private function typedAmount(int $amount, array $others = [], ?int $charged = null): Order
    {
        return Order::imported('CMD-1', TestWorkspace::get(), new EventReference($this->event->id(), $this->event->name(), $this->event->period()), null, [
            ...$others,
            new OrderedItem(SellableItem::unknown('Unknown', Money::cents($amount)), 1),
        ], new ImportedReceipt('sumup', 'TX1', 'TX1', new \DateTimeImmutable('2026-07-10 15:00'), Money::cents($charged ?? $amount), Money::zero(), PaymentMethod::Cash, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);
    }

    private function unknownLine(Order $order): OrderLine
    {
        return array_values(array_filter($order->lines(), static fn (OrderLine $line): bool => $line->sellsUnknownProduct()))[0];
    }
}
