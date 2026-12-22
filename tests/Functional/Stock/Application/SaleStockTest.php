<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\GetProduct\GetProductHandler;
use App\Reporting\Application\ProductMovement;
use App\Tests\Support\SellsFromStock;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class SaleStockTest extends KernelTestCase
{
    use SellsFromStock;

    public function testOrdersSellTheOldestStockFirstAndCostWhatItWasPaid(): void
    {
        $this->restock($this->sticker, null, 10, 500);
        $this->restock($this->sticker, null, 10, 1_000);

        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 12)]);
        $this->clear();

        self::assertSame(700, self::getContainer()->get(GetOrderHandler::class)((string) $order->id())->costOfGoods);
        $product = $this->product($this->sticker);
        self::assertSame(8, $product->onHand);
        self::assertSame(100, $product->stockUnitCost);
        self::assertSame(100, $product->buyingPrice, 'the last purchase price becomes the buying price');
        self::assertFalse($product->lowStock);
    }

    public function testSellingMoreThanTheStockGoesNegativeAtTheLastPurchasePrice(): void
    {
        $this->restock($this->tshirt, 'M', 1, 1_000);

        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'M', 3)]);
        $this->clear();

        self::assertSame(3_000, self::getContainer()->get(GetOrderHandler::class)((string) $order->id())->costOfGoods);
        $product = $this->product($this->tshirt);
        self::assertSame(-2, $product->onHand);
        self::assertTrue($product->negativeStock);
        self::assertSame([
            ['variant' => 'S', 'onHand' => 0, 'low' => true, 'negative' => false],
            ['variant' => 'M', 'onHand' => -2, 'low' => true, 'negative' => true],
        ], $product->stock);
    }

    public function testRestockingAVariantUnderAnotherSpellingFeedsTheSameItem(): void
    {
        $this->restock($this->tshirt, 'S', 2, 1_000);
        $this->clear();
        $this->restock($this->tshirt, 's ', 3, 1_500);
        $this->clear();

        self::assertSame(1, self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM stock_item WHERE product_id = ? AND variant = ?', [Ulid::fromString($this->tshirt)->toRfc4122(), 'S']));
        self::assertSame(5, $this->product($this->tshirt)->stock[0]['onHand']);
    }

    public function testRefundingAnOrderKeepsTheSaleAndTakesItsUnitsBackAsAReturn(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 4)]);

        self::getContainer()->get(RefundOrderHandler::class)((string) $order->id());
        $this->clear();

        $product = $this->product($this->sticker);
        self::assertSame(10, $product->onHand);
        self::assertSame(0, $product->unitsSold, 'a refunded order no longer counts as a sale');
        self::assertSame([0, 0], [$this->event()->orderCount, $this->event()->turnover]);
        self::assertNotNull(self::getContainer()->get(GetOrderHandler::class)((string) $order->id())->refundedAt);
        $movements = self::getContainer()->get(GetProductHandler::class)($this->sticker)->movements;
        self::assertEqualsCanonicalizing([['return', 4, '/orders/'.$order->id()], ['sale', -4, '/orders/'.$order->id()], ['purchase', 10, null]], array_map(static fn (ProductMovement $movement): array => [$movement->kind, $movement->quantity, $movement->link], $movements));
    }
}
