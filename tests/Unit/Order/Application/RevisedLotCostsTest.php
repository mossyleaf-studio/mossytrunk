<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Application;

use App\Order\Application\RevisedLotCosts;
use App\Order\Domain\Basket;
use App\Order\Domain\NoChannelCharges;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\Product;
use App\Shared\Domain\Money;
use App\Stock\Domain\LotRevision;
use App\Stock\Domain\StockItem;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class RevisedLotCostsTest extends TestCase
{
    public function testARefundedOrderIsSkippedAndTheOthersFollowTheRevision(): void
    {
        $sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $refunded = $this->orderOf($sticker, 'CMD-1');
        $refunded->refund(new \DateTimeImmutable('2026-07-11'));
        $open = $this->orderOf($sticker, 'CMD-2');
        $orders = $this->createStub(OrderRepository::class);
        $orders->method('selling')->willReturn([$refunded, $open]);
        $orders->method('using')->willReturn([]);

        new RevisedLotCosts($orders)->follow(StockItem::open($sticker, null), new LotRevision(Money::cents(2_000), 100, Money::cents(1_000), 30));

        self::assertSame([200, 333], [$refunded->costOfGoods()->amount(), $open->costOfGoods()->amount()]);
    }

    private function orderOf(Product $product, string $reference): Order
    {
        $item = (new OrderedItem($product->sellable(null), 10))->costing(Money::cents(200));

        return Order::placeOn($reference, new Ulid(), TestWorkspace::get(), new \DateTimeImmutable('2026-07-10'), new Basket([$item]), new NoChannelCharges());
    }
}
