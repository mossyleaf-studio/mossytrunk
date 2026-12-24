<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Discount\Application\DiscountTargets;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountTrigger;
use App\Discount\Domain\Exception\DiscountNotValidOn;
use App\Discount\Domain\Exception\NotAManualDiscount;
use App\Discount\Domain\ValidityPeriod;
use App\Event\Domain\Event;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\Exception\DiscountAlreadyGranted;
use App\Order\Domain\Exception\RefundedOrderLocked;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Product\Domain\Product;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\Recorded;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderManualDiscountTest extends TestCase
{
    private Event $event;
    private Product $sticker;

    protected function setUp(): void
    {
        $this->event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $this->sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestCategory::get(), TestMoment::get());
    }

    public function testAGiftTakesWhatTheAutomaticDiscountsLeftToPay(): void
    {
        $order = $this->order([new AppliedDiscount('3 stickers pour 10 €', Money::cents(200))]);

        $order->discounts()->grant($this->manual('Cadeau', DiscountAction::percentOff(10_000))->grantOn(...));

        self::assertSame(['3 stickers pour 10 €' => 200, 'Cadeau' => 1_000], $this->amounts($order));
        self::assertSame(0, $order->figures()->total()->amount());
        self::assertTrue($order->appliedDiscounts()[1]->isManual());
    }

    public function testManualDiscountsFollowEachOtherAndAreSettledAgainWhenOneIsWithdrawn(): void
    {
        $order = $this->order();
        $tenPercent = $this->manual('Fidélité', DiscountAction::percentOff(1_000));
        $order->discounts()->grant($tenPercent->grantOn(...));
        $order->discounts()->grant($this->manual('Prix ami', DiscountAction::fixedPrice(Money::cents(800)))->grantOn(...));
        $order->discounts()->grant($this->manual('Bon d\'achat', DiscountAction::amountOff(Money::cents(5_000)))->grantOn(...));

        self::assertSame(['Fidélité' => 120, 'Prix ami' => 280, 'Bon d\'achat' => 800], $this->amounts($order));

        $order->discounts()->withdraw($tenPercent->id());

        self::assertSame(['Prix ami' => 400, 'Bon d\'achat' => 800], $this->amounts($order));
        self::assertSame(0, $order->figures()->total()->amount());
    }

    public function testOnlyAManualDiscountValidOnTheOrderDateIsGrantedOnceOnAnOrderStillOpen(): void
    {
        $order = $this->order();
        $gift = $this->manual('Cadeau', DiscountAction::percentOff(10_000));
        $order->discounts()->grant($gift->grantOn(...));

        DomainExceptions::assertThrown(new DiscountAlreadyGranted('Cadeau', 'CMD-1'), fn () => $order->discounts()->grant($gift->grantOn(...)));
        DomainExceptions::assertThrown(new NotAManualDiscount('Lot'), fn () => $order->discounts()->grant(DiscountRule::create(TestWorkspace::get(), 'Lot', [DiscountTargets::on(1, $this->sticker)], DiscountAction::percentOff(1_000))->grantOn(...)));
        DomainExceptions::assertThrown(new DiscountNotValidOn('Été', $order->placedAt()), fn () => $order->discounts()->grant($this->manual('Été', DiscountAction::percentOff(1_000), ValidityPeriod::between(new \DateTimeImmutable('2026-08-01'), null))->grantOn(...)));
        DomainExceptions::assertThrown(new NotFound('discount', (string) $gift->id()), fn () => $this->order()->discounts()->withdraw($gift->id()));

        $order->refund(new \DateTimeImmutable('2026-07-11'));
        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-1'), fn () => $order->discounts()->grant(DiscountRule::create(TestWorkspace::get(), 'Lot', [DiscountTargets::on(1, $this->sticker)], DiscountAction::percentOff(1_000))->grantOn(...)));
        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-1'), fn () => $order->discounts()->withdraw($gift->id()));
    }

    public function testARuleDiscountOfTheSameRuleDoesNotBlockGrantingItByHand(): void
    {
        $gift = $this->manual('Cadeau', DiscountAction::percentOff(1_000));
        $order = $this->order([new AppliedDiscount('Offre', Money::cents(100), $gift->id())]);

        $order->discounts()->grant($gift->grantOn(...));

        self::assertSame(['Offre' => 100, 'Cadeau' => 110], $this->amounts($order));
    }

    public function testAGiftNeverTakesALineBelowNothing(): void
    {
        $print = Product::create(TestWorkspace::get(), 'PRT', 'Print', Money::cents(399), TestCategory::get(), TestMoment::get());
        $freeStickers = new AppliedDiscount('2 stickers offerts', Money::cents(800), new Ulid(), covers: [new CoveredUnits($this->sticker->id(), null, 2)]);
        $order = Order::place('CMD-1', TestWorkspace::get(), new EventReference($this->event->id(), $this->event->name(), $this->event->period()), new \DateTimeImmutable('2026-07-10 15:00', new \DateTimeZone('Europe/Paris')), new Basket([new OrderedItem($this->sticker->sellable(null), 2), new OrderedItem($print->sellable(null), 2)], [$freeStickers]), null, []);

        $order->discounts()->grant($this->manual('Cadeau', DiscountAction::percentOff(10_000))->grantOn(...));

        self::assertSame([800, 798], array_map(static fn (OrderLine $line): int => Recorded::discountOf($line)->amount(), $order->lines()));
        self::assertSame([0, 0], array_map(static fn (OrderLine $line): int => $line->total()->subtract(Recorded::discountOf($line))->amount(), $order->lines()));
        self::assertSame(['2 stickers offerts' => 800, 'Cadeau' => 798], $this->amounts($order));
        self::assertSame(1_598, $order->figures()->discountTotal()->amount());
        self::assertSame(0, $order->figures()->total()->amount());
    }

    public function testAPartialGiftIsSharedOnWhatTheLinesStillCost(): void
    {
        $print = Product::create(TestWorkspace::get(), 'PRT', 'Print', Money::cents(399), TestCategory::get(), TestMoment::get());
        $freeStickers = new AppliedDiscount('2 stickers offerts', Money::cents(800), new Ulid(), covers: [new CoveredUnits($this->sticker->id(), null, 2)]);
        $order = Order::place('CMD-1', TestWorkspace::get(), new EventReference($this->event->id(), $this->event->name(), $this->event->period()), new \DateTimeImmutable('2026-07-10 15:00', new \DateTimeZone('Europe/Paris')), new Basket([new OrderedItem($this->sticker->sellable(null), 2), new OrderedItem($print->sellable(null), 2)], [$freeStickers]), null, []);

        $order->discounts()->grant($this->manual('Moitié', DiscountAction::percentOff(5_000))->grantOn(...));

        self::assertSame([800, 399], array_map(static fn (OrderLine $line): int => Recorded::discountOf($line)->amount(), $order->lines()));
        self::assertSame(1_199, $order->figures()->discountTotal()->amount());
    }

    /**
     * @param list<AppliedDiscount> $discounts
     */
    private function order(array $discounts = []): Order
    {
        return Order::place('CMD-1', TestWorkspace::get(), new EventReference($this->event->id(), $this->event->name(), $this->event->period()), new \DateTimeImmutable('2026-07-10 15:00', new \DateTimeZone('Europe/Paris')), new Basket([new OrderedItem($this->sticker->sellable(null), 3)], $discounts), null, []);
    }

    private function manual(string $name, DiscountAction $action, ?ValidityPeriod $validity = null): DiscountRule
    {
        return DiscountRule::create(TestWorkspace::get(), $name, [], $action, $validity, DiscountTrigger::Manual);
    }

    /**
     * @return array<string, int>
     */
    private function amounts(Order $order): array
    {
        return array_column(array_map(static fn (AppliedDiscount $discount): array => [$discount->label, $discount->amount->amount()], $order->appliedDiscounts()), 1, 0);
    }
}
