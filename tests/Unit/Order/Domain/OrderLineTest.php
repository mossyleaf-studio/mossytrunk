<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\Basket;
use App\Order\Domain\Exception\InvalidOrderQuantity;
use App\Order\Domain\Exception\LineAlreadyIdentified;
use App\Order\Domain\Exception\UnknownProductChosen;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderSupply;
use App\Order\Domain\Takings;
use App\Product\Domain\Product;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderLineTest extends TestCase
{
    public function testACopiedLineAndSupplyKeepWhenTheyWereTaken(): void
    {
        $sticker = $this->sticker();
        $source = $this->orderOf($sticker);
        $target = $this->orderOf($sticker);
        $supply = new OrderSupply($source, new ItemKey(new Ulid(), null), $sticker->sellable(null), 1, Money::cents(10));

        $line = $source->lines()[0]->copyInto($target);
        $copiedSupply = $supply->copyInto($target);

        self::assertFalse($line->id()->equals($source->lines()[0]->id()));
        self::assertTrue($line->takings()->entries()[0]->takenWith->equals($source->lines()[0]->takings()->entries()[0]->takenWith));
        self::assertFalse($copiedSupply->id()->equals($supply->id()));
        self::assertTrue($copiedSupply->takings()->entries()[0]->takenWith->equals($supply->takings()->entries()[0]->takenWith));
    }

    public function testUnitsAddedToALineAndToASupplyKeepTheirOwnMoment(): void
    {
        $sticker = $this->sticker();
        $order = $this->orderOf($sticker);
        $line = $order->lines()[0];
        $supply = new OrderSupply($order, new ItemKey(new Ulid(), null), $sticker->sellable(null), 2, Money::cents(10));
        $later = new Ulid();

        $line->add(Takings::at($later, 3), Money::cents(30));
        $supply->add(Takings::at($later, 1), Money::cents(5));

        self::assertSame([4, 3], [$line->quantity(), $supply->quantity()]);
        self::assertSame([1, 3], array_map(static fn ($taking): int => $taking->quantity, $line->takings()->entries()));
        self::assertSame([2, 1], array_map(static fn ($taking): int => $taking->quantity, $supply->takings()->entries()));
        self::assertTrue($supply->takings()->entries()[1]->takenWith->equals($later));
    }

    public function testAQuantityAddedToALineIsPositive(): void
    {
        $this->expectException(InvalidOrderQuantity::class);

        $this->orderOf($this->sticker())->lines()[0]->add(Takings::at(new Ulid(), 0), null);
    }

    public function testAQuantityAddedToASupplyIsPositive(): void
    {
        $sticker = $this->sticker();
        $supply = new OrderSupply($this->orderOf($sticker), new ItemKey(new Ulid(), null), $sticker->sellable(null), 1, Money::cents(10));

        $this->expectException(InvalidOrderQuantity::class);
        $supply->add(Takings::at(new Ulid(), 0), Money::cents(1));
    }

    public function testAKnownLineIsNotIdentifiedAgain(): void
    {
        $sticker = $this->sticker();

        $this->expectException(LineAlreadyIdentified::class);
        $this->orderOf($sticker)->lines()[0]->identify($sticker->sellable(null), null);
    }

    public function testAnUnknownLineIsIdentifiedWithAKnownProductOnly(): void
    {
        $unknown = new SellableItem(null, null, 'Mystery', Money::cents(100), Money::zero(), null);
        $line = $this->orderOf($this->sticker(), $unknown)->lines()[1];

        $this->expectException(UnknownProductChosen::class);
        $line->identify($unknown, null);
    }

    public function testALineWithoutProductMarkedOutsideTheCatalogueKeepsItsFiguresAndRecordsAZeroCost(): void
    {
        $sticker = $this->sticker();
        $order = $this->orderOf($sticker, SellableItem::unknown('Mug', Money::cents(250)));
        $line = $order->lines()[1];
        self::assertCount(1, array_filter($order->lines(), static fn ($line): bool => null === $line->productId() && !$line->isOutsideCatalogue()));

        $order->lineSet()->markOutsideCatalogue($line->id());
        $order->lineSet()->markOutsideCatalogue($line->id());

        self::assertSame([true, 'Mug', 1, 250, 0, false], [$line->isOutsideCatalogue(), $line->label(), $line->quantity(), $line->unitPrice()->amount(), $line->knownCost()?->amount(), $line->hasUnknownCost()]);
        self::assertCount(0, array_filter($order->lines(), static fn ($line): bool => null === $line->productId() && !$line->isOutsideCatalogue()));
        self::assertSame(650, $order->figures()->total()->amount());
    }

    public function testALineSoldOutsideTheCatalogueFromTheStartIsNotUnidentified(): void
    {
        $line = $this->orderOf($this->sticker(), SellableItem::outsideCatalogue('Mug', 'Bleu', Money::cents(250)))->lines()[1];

        self::assertSame([true, null, 'Mug — Bleu'], [$line->isOutsideCatalogue(), $line->productId(), $line->label()]);
    }

    public function testALineWithAProductIsNotMarkedOutsideTheCatalogue(): void
    {
        $order = $this->orderOf($this->sticker());

        $this->expectException(LineAlreadyIdentified::class);
        $order->lineSet()->markOutsideCatalogue($order->lines()[0]->id());
    }

    public function testALineOutsideTheCatalogueCanStillBeIdentifiedAndLosesTheMark(): void
    {
        $sticker = $this->sticker();
        $order = $this->orderOf($sticker, SellableItem::outsideCatalogue('Mug', null, Money::cents(250)));
        $line = $order->lines()[1];

        $order->lineSet()->identify($line->id(), $sticker->sellable(null), null);

        self::assertSame([false, true, true], [$line->isOutsideCatalogue(), null !== $line->productId(), $line->hasUnknownCost()]);
    }

    public function testAMergeKeepsTheMarkAndNeverJoinsTwoLinesOutsideTheCatalogue(): void
    {
        $mug = SellableItem::outsideCatalogue('Mug', null, Money::cents(250));
        $sticker = $this->sticker();
        $order = $this->orderOf($sticker, $mug);
        $other = $this->orderOf($sticker, $mug);

        $order->lineSet()->absorb($other->lines());

        self::assertSame([false, true, true], array_map(static fn ($line): bool => $line->isOutsideCatalogue(), $order->lines()));
    }

    private function sticker(): Product
    {
        return Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestCategory::get(), TestMoment::get());
    }

    private function orderOf(Product $sticker, ?SellableItem $other = null): Order
    {
        $items = [new OrderedItem($sticker->sellable(null), 1)];
        if (null !== $other) {
            $items[] = new OrderedItem($other, 1);
        }

        return Order::placeOn('CMD-1', new Ulid(), TestWorkspace::get(), new \DateTimeImmutable('2026-07-10'), new Basket($items), []);
    }
}
