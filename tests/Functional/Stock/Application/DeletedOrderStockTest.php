<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\DeleteOrder\DeleteOrderHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\IdentifyOrderLine\IdentifyOrderLine;
use App\Order\Application\IdentifyOrderLine\IdentifyOrderLineHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\MarkOrderLineOutsideCatalogue\MarkOrderLineOutsideCatalogue;
use App\Order\Application\MarkOrderLineOutsideCatalogue\MarkOrderLineOutsideCatalogueHandler;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\GetProduct\GetProductHandler;
use App\Shared\Domain\Money;
use App\Stock\Application\GetProductStock\GetProductStockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\SellsFromStock;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DeletedOrderStockTest extends KernelTestCase
{
    use SellsFromStock;

    public function testDeletingAnOrderErasesItsWithdrawalAsIfItNeverHappened(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 4)]);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(10, $this->product($this->sticker)->onHand);
        $lots = self::getContainer()->get(GetProductStockHandler::class)($this->sticker)[0]->lots;
        self::assertSame([['purchase', 10, 10]], array_map(static fn (array $lot): array => [$lot['origin'], $lot['quantity'], $lot['remaining']], $lots));
        self::assertSame(['purchase'], array_column(self::getContainer()->get(GetProductHandler::class)($this->sticker)->movements, 'kind'));
    }

    public function testDeletingAnOrderCountedByALaterInventoryLeavesTheCount(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 5)]));
        $this->clear();
        self::assertSame(5, $this->product($this->sticker)->onHand);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(5, $this->product($this->sticker)->onHand);
    }

    public function testDeletingAnOrderPlacedAfterAnInventoryGivesItsUnitsBack(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 10)]));
        $order = $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 2)]);
        $this->clear();
        self::assertSame(8, $this->product($this->sticker)->onHand);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(10, $this->product($this->sticker)->onHand);
    }

    public function testDeletingAnOrderDoesNotGiveBackUnitsALaterInventoryAlreadyCounted(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $first = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 7)]));
        $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 6)]));
        $this->clear();

        self::getContainer()->get(DeleteOrderHandler::class)((string) $first->id());
        $this->clear();

        self::assertSame(6, $this->product($this->sticker)->onHand);
    }

    public function testDeletingARefundedOrderErasesBothItsSaleAndItsReturn(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 4)]);
        self::getContainer()->get(RefundOrderHandler::class)((string) $order->id());

        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(10, $this->product($this->sticker)->onHand);
        $lots = self::getContainer()->get(GetProductStockHandler::class)($this->sticker)[0]->lots;
        self::assertSame([['purchase', 10, 10]], array_map(static fn (array $lot): array => [$lot['origin'], $lot['quantity'], $lot['remaining']], $lots));
    }

    public function testDeletingARefundedOrderCountedByALaterInventoryDoesNotOpenAGap(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(RefundOrderHandler::class)((string) $order->id());
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 10)]));

        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame([10, 0], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);
    }

    public function testDeletingARefundedOrderBetweenTwoInventoriesNarrowsTheSecondGapAndLaterOrdersTakeFromStock(): void
    {
        $first = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 5)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 2)]));
        self::getContainer()->get(RefundOrderHandler::class)((string) $first->id());
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 5)]));
        $this->place('2026-07-11 18:00', [new RequestedLine($this->tshirt, 'S', 5)]);
        $this->clear();
        self::assertSame(2, $this->product($this->tshirt)->onHand);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $first->id());
        $this->clear();

        self::assertSame([0, 0], [$this->product($this->tshirt)->onHand, $this->checks()[1]->unexplainedUnits]);
    }

    public function testDeletingAnOrderWhoseUnknownLineWasIdentifiedAfterAnInventoryLeavesTheCount(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
        $this->restock($this->sticker, null, 10, 1_000);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-FREE', new \DateTimeImmutable('2026-07-10T12:00:00Z'), Money::cents(400), [ExternalSales::line('', Money::cents(400), 1)]),
        ]);
        self::getContainer()->get(ImportSalesHandler::class)('sumup');
        $this->clear();
        $orderId = self::getContainer()->get(ListOrdersHandler::class)()[0]->id;
        $lineId = self::getContainer()->get(GetOrderHandler::class)($orderId)->lines[0]['id'];
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 10)]));
        self::getContainer()->get(IdentifyOrderLineHandler::class)(new IdentifyOrderLine($orderId, $lineId, $this->sticker));
        $this->clear();
        self::assertSame(9, $this->product($this->sticker)->onHand);

        self::getContainer()->get(DeleteOrderHandler::class)($orderId);
        $this->clear();

        self::assertSame(10, $this->product($this->sticker)->onHand, 'the unit left the stock after the inventory, so it goes back');
    }

    public function testRefundingAndDeletingAnOrderMovesTheStockOfItsProductLineOnly(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
        $this->restock($this->sticker, null, 10, 1_000);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-MIXED', new \DateTimeImmutable('2026-07-10T12:00:00Z'), Money::cents(700), [ExternalSales::line('', Money::cents(400), 1), ExternalSales::line('', Money::cents(300), 1)]),
        ]);
        self::getContainer()->get(ImportSalesHandler::class)('sumup');
        $this->clear();
        $orderId = self::getContainer()->get(ListOrdersHandler::class)()[0]->id;
        [$first, $second] = array_column(self::getContainer()->get(GetOrderHandler::class)($orderId)->lines, 'id');
        self::getContainer()->get(MarkOrderLineOutsideCatalogueHandler::class)(new MarkOrderLineOutsideCatalogue($orderId, $first));
        self::getContainer()->get(IdentifyOrderLineHandler::class)(new IdentifyOrderLine($orderId, $second, $this->sticker));
        $this->clear();
        self::assertSame(9, $this->product($this->sticker)->onHand);

        self::getContainer()->get(RefundOrderHandler::class)($orderId);
        $this->clear();
        self::assertSame(10, $this->product($this->sticker)->onHand);

        self::getContainer()->get(DeleteOrderHandler::class)($orderId);
        $this->clear();
        self::assertSame(10, $this->product($this->sticker)->onHand);
    }
}
