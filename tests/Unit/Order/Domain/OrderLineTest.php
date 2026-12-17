<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Event\Domain\Event;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\Exception\InvalidOrderQuantity;
use App\Order\Domain\Exception\LineAlreadyIdentified;
use App\Order\Domain\Exception\UnknownProductChosen;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Product\Domain\Product;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class OrderLineTest extends TestCase
{
    private Product $print;

    protected function setUp(): void
    {
        $this->print = Product::create(TestWorkspace::get(), 'PRT', 'Print', Money::cents(400), TestProductType::get(), TestMoment::get());
    }

    public function testALineAddsTheUnitsAnInventoryGapExplainedToItsOwn(): void
    {
        $line = new OrderLine($this->order(), $this->print->sellable(null), 2, Money::cents(100), 1);

        $line->add(3, Money::cents(50), 2);

        self::assertSame([5, 3], [$line->quantity(), $line->explained()]);
    }

    public function testAddingNoUnitIsRefused(): void
    {
        $line = new OrderLine($this->order(), $this->print->sellable(null), 2, null);

        DomainExceptions::assertThrown(new InvalidOrderQuantity(), fn () => $line->add(0, null));
    }

    public function testOnlyAnUnknownLineIsIdentifiedAsAKnownProduct(): void
    {
        $known = new OrderLine($this->order(), $this->print->sellable(null), 1, null);
        $unknown = new OrderLine($this->order(), SellableItem::unknown('Unknown', Money::cents(400)), 1, null);

        DomainExceptions::assertThrown(new LineAlreadyIdentified('Print'), fn () => $known->identify($this->print->sellable(null), null));
        DomainExceptions::assertThrown(new UnknownProductChosen(), fn () => $unknown->identify(SellableItem::unknown('Other', Money::cents(400)), null));
    }

    private function order(): Order
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));

        return Order::place('CMD-1', TestWorkspace::get(), new EventReference($event->id(), $event->name(), $event->period()), new \DateTimeImmutable('2026-07-10 12:00'), new Basket([new OrderedItem($this->print->sellable(null), 1)]), null, []);
    }
}
