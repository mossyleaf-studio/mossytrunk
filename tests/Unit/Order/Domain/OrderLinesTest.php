<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\Basket;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLines;
use App\Product\Domain\Product;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderLinesTest extends TestCase
{
    public function testTheLinesOfAnItemAreListedWhateverTheirPositionInTheOrder(): void
    {
        $sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $tshirt = Product::create(TestWorkspace::get(), 'TS', 'T-shirt', Money::cents(2_000), TestProductType::get(), TestMoment::get());
        $order = Order::placeOn('CMD-1', new Ulid(), TestWorkspace::get(), new \DateTimeImmutable('2026-07-10'), new Basket([
            new OrderedItem($sticker->sellable(null), 1),
            new OrderedItem($tshirt->sellable(null), 1),
        ]), []);
        $lines = new OrderLines($order, new ArrayCollection($order->lines()));

        self::assertSame([$order->lines()[1]], $lines->matching(new ItemKey($tshirt->id(), null)));
    }
}
