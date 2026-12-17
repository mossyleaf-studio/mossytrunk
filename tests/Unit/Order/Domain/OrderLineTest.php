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
use App\Product\Domain\Product;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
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
        $supply = new OrderSupply($source, new Ulid(), $sticker->sellable(null), 1, Money::cents(10));

        $line = $source->lines()[0]->copyInto($target);
        $copiedSupply = $supply->copyInto($target);

        self::assertFalse($line->id()->equals($source->lines()[0]->id()));
        self::assertTrue($line->takenWith()->equals($source->lines()[0]->takenWith()));
        self::assertFalse($copiedSupply->id()->equals($supply->id()));
        self::assertTrue($copiedSupply->takenWith()->equals($supply->takenWith()));
    }

    public function testAQuantityAddedToALineIsPositive(): void
    {
        $this->expectException(InvalidOrderQuantity::class);

        $this->orderOf($this->sticker())->lines()[0]->add(0, null);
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

    private function sticker(): Product
    {
        return Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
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
