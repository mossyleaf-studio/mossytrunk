<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Planning;

use App\Domain\Event\Event;
use App\Domain\Planning\EventDays;
use App\Domain\Planning\Exception\RestockFromAnotherSupplier;
use App\Domain\Planning\PlacedOrder;
use App\Domain\Planning\Restock;
use App\Domain\Planning\StepState;
use App\Domain\Product\Product;
use App\Domain\Purchasing\Exception\NonPositiveLeadTime;
use App\Domain\Purchasing\PurchasedItem;
use App\Domain\Purchasing\Supplier;
use App\Domain\Purchasing\SupplierOrder;
use App\Domain\Shared\BusinessTime;
use App\Domain\Shared\DateRange;
use App\Domain\Shared\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class RestockTest extends TestCase
{
    private Supplier $printer;

    private Event $event;

    protected function setUp(): void
    {
        $this->printer = Supplier::create(TestWorkspace::get(), 'Imprimerie du Lac');
        $this->event = self::event('2026-07-12', '2026-07-13');
    }

    public function testARestockForAnEventIsOrderedLeadDaysBeforeItsReadyByDay(): void
    {
        $event = $this->event;
        $days = self::daysOf($event);

        $restock = Restock::plan(TestWorkspace::get(), $this->printer->id(), '  stickers holo ', $event->id(), 10);

        self::assertSame($this->printer->id(), $restock->supplierId());
        self::assertSame(TestWorkspace::get(), $restock->workspace());
        self::assertSame('stickers holo', $restock->note());
        self::assertSame($event->id(), $restock->eventId());
        self::assertNull($restock->day());
        self::assertSame(10, $restock->leadDays());
        self::assertSame('2026-07-12 00:00', $restock->targetDay($days)->format('Y-m-d H:i'));
        self::assertSame('2026-07-09 00:00', $restock->readyBy($days)->format('Y-m-d H:i'));
        self::assertSame('2026-06-29 00:00', $restock->orderBy($days)->format('Y-m-d H:i'));
        self::assertFalse($restock->isOrdered());
        self::assertNull($restock->orderedOn());
        self::assertNull($restock->supplierOrderId());
    }

    public function testTheEventsOwnMarginWinsAndItFollowsItsReschedule(): void
    {
        $event = $this->event;
        $restock = Restock::plan(TestWorkspace::get(), $this->printer->id(), null, $event->id(), 7);

        $event->planReadiness(0);

        self::assertSame('2026-07-05', BusinessTime::day($restock->orderBy(self::daysOf($event))));

        $event->reschedule(DateRange::fromDates(BusinessTime::at('2026-08-01'), BusinessTime::at('2026-08-02')));

        self::assertSame('2026-07-25', BusinessTime::day($restock->orderBy(self::daysOf($event))));
    }

    public function testABlankNoteIsNone(): void
    {
        self::assertNull(Restock::plan(TestWorkspace::get(), $this->printer->id(), '  ', $this->event->id(), 1)->note());
    }

    public function testTheOrderByDayStaysAParisDayAcrossDaylightSaving(): void
    {
        $event = self::event('2026-04-05', '2026-04-06');
        $restock = Restock::plan(TestWorkspace::get(), $this->printer->id(), null, $event->id(), 7);

        self::assertSame('2026-03-26 00:00 Europe/Paris', $restock->orderBy(self::daysOf($event))->format('Y-m-d H:i e'));
        self::assertSame('2026-03-26', BusinessTime::day($restock->orderBy(self::daysOf($event))));
    }

    public function testTheLeadTimeIsAtLeastOneDay(): void
    {
        $this->expectException(NonPositiveLeadTime::class);

        Restock::plan(TestWorkspace::get(), $this->printer->id(), null, $this->event->id(), 0);
    }

    public function testALegacyRestockOnADayKeepsThatDayAsItsTarget(): void
    {
        $restock = self::onLegacyDay($this->restock(), '2026-07-09');

        self::assertNull($restock->eventId());
        self::assertSame('2026-07-09', $restock->day()?->format('Y-m-d'));
        self::assertSame('2026-07-09 00:00', $restock->targetDay(null)->format('Y-m-d H:i'));
        self::assertSame('2026-07-09 00:00', $restock->readyBy(null)->format('Y-m-d H:i'));
        self::assertSame('2026-06-29 00:00', $restock->orderBy(null)->format('Y-m-d H:i'));
    }

    public function testReviseChangesEverything(): void
    {
        $restock = Restock::plan(TestWorkspace::get(), $this->printer->id(), 'stickers', $this->event->id(), 10);
        $textile = Supplier::create(TestWorkspace::get(), 'Atelier Textile');
        $event = self::event('2026-09-08', '2026-09-09');

        $restock->revise($textile->id(), 'tote bags', $event->id(), 20, 'Imprimerie du Lac');

        self::assertSame($textile->id(), $restock->supplierId());
        self::assertSame('tote bags', $restock->note());
        self::assertSame($event->id(), $restock->eventId());
        self::assertSame(20, $restock->leadDays());
        self::assertSame('2026-08-16', BusinessTime::day($restock->orderBy(self::daysOf($event))));
    }

    public function testRevisingALegacyRestockMovesItOntoAnEvent(): void
    {
        $restock = self::onLegacyDay($this->restock(), '2026-07-09');
        $event = self::event('2026-09-08', '2026-09-09');

        $restock->revise($this->printer->id(), null, $event->id(), 10, 'Imprimerie du Lac');

        self::assertNull($restock->day());
        self::assertSame($event->id(), $restock->eventId());
        self::assertSame('2026-09-08', BusinessTime::day($restock->targetDay(self::daysOf($event))));
        self::assertSame('2026-08-26', BusinessTime::day($restock->orderBy(self::daysOf($event))));
    }

    public function testReviseKeepsTheRules(): void
    {
        $restock = $this->restock();

        $this->expectException(NonPositiveLeadTime::class);

        $restock->revise($this->printer->id(), null, $this->event->id(), -2, 'Imprimerie du Lac');
    }

    public function testReviseCannotMoveAnOrderedRestockAwayFromItsOrdersSupplier(): void
    {
        $restock = $this->restock();
        $restock->orderedThrough($this->order($this->printer, '2026-06-28'), 'Imprimerie du Lac');

        $this->expectExceptionObject(new RestockFromAnotherSupplier('Imprimerie du Lac'));

        $restock->revise(Supplier::create(TestWorkspace::get(), 'Atelier Textile')->id(), null, $this->event->id(), 10, 'Imprimerie du Lac');
    }

    public function testTickingMarksItOrderedOnThatDayThenUntickingClearsIt(): void
    {
        $restock = $this->restock();

        $restock->markOrdered(BusinessTime::at('2026-06-30 18:45'));

        self::assertTrue($restock->isOrdered());
        self::assertSame('2026-06-30', $restock->orderedOn()?->format('Y-m-d'));

        $restock->markNotOrdered();

        self::assertFalse($restock->isOrdered());
        self::assertNull($restock->orderedOn());
    }

    public function testASupplierOrderOfItsSupplierOrdersIt(): void
    {
        $restock = $this->restock();
        $order = $this->order($this->printer, '2026-06-28');

        $restock->orderedThrough($order, 'Imprimerie du Lac');

        self::assertTrue($restock->isOrdered());
        self::assertSame($order->id, $restock->supplierOrderId());
        self::assertSame('2026-06-28', $restock->orderedOn()?->format('Y-m-d'));

        $restock->markNotOrdered();

        self::assertNull($restock->supplierOrderId());
        self::assertNull($restock->orderedOn());
    }

    public function testTickingALinkedRestockDropsTheLink(): void
    {
        $restock = $this->restock();
        $restock->orderedThrough($this->order($this->printer, '2026-06-28'), 'Imprimerie du Lac');

        $restock->markOrdered(BusinessTime::at('2026-06-30'));

        self::assertNull($restock->supplierOrderId());
        self::assertSame('2026-06-30', $restock->orderedOn()?->format('Y-m-d'));
    }

    public function testItFollowsTheNewDateOfItsOrder(): void
    {
        $restock = $this->restock();
        $order = $this->order($this->printer, '2026-06-28');
        $restock->orderedThrough($order, 'Imprimerie du Lac');

        $restock->followOrder(new PlacedOrder($order->id, $this->printer->id(), new \DateTimeImmutable('2026-06-25')));

        self::assertSame($order->id, $restock->supplierOrderId());
        self::assertSame('2026-06-25', $restock->orderedOn()?->format('Y-m-d'));
    }

    public function testItLeavesAnOrderMovedToAnotherSupplierAndStaysOrdered(): void
    {
        $restock = $this->restock('stickers');
        $order = $this->order($this->printer, '2026-06-28');
        $restock->orderedThrough($order, 'Imprimerie du Lac');

        $restock->followOrder(new PlacedOrder($order->id, Supplier::create(TestWorkspace::get(), 'Atelier Textile')->id(), new \DateTimeImmutable('2026-06-27')));

        self::assertNull($restock->supplierOrderId());
        self::assertSame('2026-06-27', $restock->orderedOn()?->format('Y-m-d'));
        $restock->revise($this->printer->id(), 'stickers holo', $this->event->id(), 10, 'Imprimerie du Lac');
        self::assertSame('stickers holo', $restock->note());
    }

    public function testFollowingWithoutAnOrderChangesNothing(): void
    {
        $restock = $this->restock();

        $restock->followOrder($this->order($this->printer, '2026-06-25'));

        self::assertFalse($restock->isOrdered());
    }

    public function testFollowingAnotherOrderChangesNothing(): void
    {
        $restock = $this->restock();
        $restock->orderedThrough($this->order($this->printer, '2026-06-28'), 'Imprimerie du Lac');

        $restock->followOrder($this->order($this->printer, '2026-06-25'));

        self::assertSame('2026-06-28', $restock->orderedOn()?->format('Y-m-d'));
    }

    public function testASupplierOrderOfAnotherSupplierCannotOrderIt(): void
    {
        $restock = $this->restock();

        $this->expectExceptionObject(new RestockFromAnotherSupplier('Imprimerie du Lac'));

        $restock->orderedThrough($this->order(Supplier::create(TestWorkspace::get(), 'Atelier Textile'), '2026-06-28'), 'Imprimerie du Lac');
    }

    public function testARestockIsPastOnceItsEventHasStarted(): void
    {
        $restock = $this->restock();

        self::assertFalse($restock->isPastOn(BusinessTime::at('2026-07-11 23:00'), self::daysOf($this->event)));
        self::assertFalse($restock->isPastOn(BusinessTime::at('2026-07-12 22:00'), self::daysOf($this->event)));
        self::assertTrue($restock->isPastOn(BusinessTime::at('2026-07-13 00:30'), self::daysOf($this->event)));
    }

    public function testALegacyRestockIsPastOnceItsDayIsBehindToday(): void
    {
        $restock = self::onLegacyDay($this->restock(), '2026-07-09');

        self::assertFalse($restock->isPastOn(BusinessTime::at('2026-07-09 22:00'), null));
        self::assertTrue($restock->isPastOn(BusinessTime::at('2026-07-10 00:30'), null));
    }

    public function testItsStateFollowsTheOrderByDay(): void
    {
        $restock = $this->restock();

        self::assertSame(StepState::Upcoming, $restock->stateOn(BusinessTime::at('2026-06-28 23:30'), self::daysOf($this->event)));
        self::assertSame(StepState::Upcoming, $restock->stateOn(BusinessTime::at('2026-06-29 23:30'), self::daysOf($this->event)));
        self::assertSame(StepState::Late, $restock->stateOn(BusinessTime::at('2026-06-30 00:10'), self::daysOf($this->event)));
        self::assertSame(StepState::Upcoming, $restock->stateOn(BusinessTime::at('2026-06-30 00:10'), self::daysOf($this->event, 2)));

        $restock->markOrdered(BusinessTime::at('2026-06-30'));

        self::assertSame(StepState::Done, $restock->stateOn(BusinessTime::at('2026-06-30 00:10'), self::daysOf($this->event)));
    }

    private function restock(?string $note = null): Restock
    {
        return Restock::plan(TestWorkspace::get(), $this->printer->id(), $note, $this->event->id(), 10);
    }

    private static function onLegacyDay(Restock $restock, string $day): Restock
    {
        (new \ReflectionProperty(Restock::class, 'eventId'))->setValue($restock, null);
        (new \ReflectionProperty(Restock::class, 'day'))->setValue($restock, BusinessTime::at($day));

        return $restock;
    }

    private function order(Supplier $supplier, string $orderedOn): PlacedOrder
    {
        $order = SupplierOrder::place('CMF-1', $supplier, new \DateTimeImmutable($orderedOn), $this->items());

        return new PlacedOrder($order->id(), $order->supplier()->id(), $order->orderedOn());
    }

    /**
     * @return list<PurchasedItem>
     */
    private function items(): array
    {
        $sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        return [new PurchasedItem($sticker->sellable(null), 100, Money::cents(2_000))];
    }

    private static function daysOf(Event $event, int $margin = 3): EventDays
    {
        return new EventDays($event->period()->start(), $event->readyBy($margin));
    }

    private static function event(string $start, string $end): Event
    {
        return Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', DateRange::fromDates(BusinessTime::at($start), BusinessTime::at($end)));
    }
}
