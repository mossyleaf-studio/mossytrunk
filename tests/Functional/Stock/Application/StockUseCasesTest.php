<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\DeleteOrder\DeleteOrderHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\IdentifyOrderLine\IdentifyOrderLine;
use App\Order\Application\IdentifyOrderLine\IdentifyOrderLineHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\MarkOrderLineOutsideCatalogue\MarkOrderLineOutsideCatalogue;
use App\Order\Application\MarkOrderLineOutsideCatalogue\MarkOrderLineOutsideCatalogueHandler;
use App\Order\Application\MergeOrders\MergeOrdersHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Order;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\GetProduct\GetProductHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Domain\ProductKind;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\GetSupplierOrder\GetSupplierOrderHandler;
use App\Purchasing\Application\MergeSupplierOrders\MergeSupplierOrdersHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\ReceiveSupplierOrder\ReceiveSupplierOrderHandler;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Reporting\Application\GetEventReport\GetEventReportHandler;
use App\Reporting\Application\ListEvents\EventSummaryView;
use App\Reporting\Application\ListEvents\ListEventsHandler;
use App\Reporting\Application\ProductMovement;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Money;
use App\Stock\Application\DismissDiscrepancy\DismissDiscrepancyHandler;
use App\Stock\Application\GetProductStock\GetProductStockHandler;
use App\Stock\Application\GetStockSheet\GetStockSheetHandler;
use App\Stock\Application\ListStockChecks\ListStockChecksHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class StockUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;
    private string $eventId;
    private string $sticker;
    private string $tshirt;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(
            new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')),
        );
        $this->sticker = (string) self::createProduct('Sticker', 400, 80, lowStockThreshold: 5);
        $this->tshirt = (string) self::createProduct('T-shirt', 2_000, 900, ['S', 'M']);
    }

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

    public function testDeletingAMergedOrderCountedByALaterInventoryLeavesTheCount(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $kept = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 1)]);
        $absorbed = $this->place('2026-07-10 16:00', [new RequestedLine($this->tshirt, 'S', 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 9), new CountedItem($this->tshirt, 'S', 8)]));
        $this->clear();

        self::getContainer()->get(MergeOrdersHandler::class)((string) $kept->id(), (string) $absorbed->id());
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $kept->id());
        $this->clear();

        self::assertSame(9, $this->product($this->sticker)->onHand, 'control: the line that was not copied');
        self::assertSame(8, $this->product($this->tshirt)->onHand, 'the units were counted at the inventory');
    }

    public function testDeletingAMergedOrderWhoseSupplyWasCountedByALaterInventoryLeavesTheCount(): void
    {
        $flyer = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Flyer', 0, typeId: (string) self::getContainer()->get(CreateProductTypeHandler::class)('Papeterie')->id(), kind: ProductKind::Supply));
        $this->restock($flyer, null, 100, 1_000);
        $this->restock($this->sticker, null, 10, 1_000);
        self::getContainer()->get(OfferSuppliesHandler::class)((string) self::getContainer()->get(SalesChannelRepository::class)->main()->id(), [$flyer]);
        $kept = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 1)]);
        $absorbed = $this->place('2026-07-10 16:00', [new RequestedLine($this->sticker, null, 1)]);
        self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([(string) $absorbed->id()], [new RequestedLine($flyer, null, 3)]));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($flyer, null, 97), new CountedItem($this->sticker, null, 8)]));
        $this->clear();

        self::getContainer()->get(MergeOrdersHandler::class)((string) $kept->id(), (string) $absorbed->id());
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $kept->id());
        $this->clear();

        self::assertSame(97, $this->product($flyer)->onHand);
    }

    public function testDeletingAnOrderThatAbsorbedALineAfterAnInventoryGivesBackOnlyTheAbsorbedUnit(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $kept = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 1)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 9)]));
        $absorbed = $this->place('2026-07-11 10:00', [new RequestedLine($this->sticker, null, 1)]);
        $this->clear();
        self::assertSame(8, $this->product($this->sticker)->onHand);

        self::getContainer()->get(MergeOrdersHandler::class)((string) $kept->id(), (string) $absorbed->id());
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $kept->id());
        $this->clear();

        self::assertSame(9, $this->product($this->sticker)->onHand);
    }

    public function testDeletingAnOrderThatAbsorbedASupplyAfterAnInventoryGivesBackOnlyTheAbsorbedUnits(): void
    {
        $flyer = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Flyer', 0, typeId: (string) self::getContainer()->get(CreateProductTypeHandler::class)('Papeterie')->id(), kind: ProductKind::Supply));
        $this->restock($flyer, null, 100, 1_000);
        $this->restock($this->sticker, null, 10, 1_000);
        self::getContainer()->get(OfferSuppliesHandler::class)((string) self::getContainer()->get(SalesChannelRepository::class)->main()->id(), [$flyer]);
        $kept = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 1)]);
        $absorbed = $this->place('2026-07-11 10:00', [new RequestedLine($this->sticker, null, 1)]);
        self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([(string) $kept->id()], [new RequestedLine($flyer, null, 3)]));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($flyer, null, 97), new CountedItem($this->sticker, null, 9)]));
        self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([(string) $absorbed->id()], [new RequestedLine($flyer, null, 2)]));
        $this->clear();
        self::assertSame(95, $this->product($flyer)->onHand);

        self::getContainer()->get(MergeOrdersHandler::class)((string) $kept->id(), (string) $absorbed->id());
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $kept->id());
        $this->clear();

        self::assertSame(97, $this->product($flyer)->onHand);
    }

    public function testDeletingAnOrderWhoseLineAbsorbedAMovedVariantAfterAnInventoryGivesBackOnlyTheUnitsTakenAfter(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 2_000, 900, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->restock($hoodie, 'M', 10, 9_000);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 1)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 9), new CountedItem($hoodie, 'M', 10)]));
        $late = $this->place('2026-07-11 10:00', [new RequestedLine($hoodie, 'M', 1)]);
        self::getContainer()->get(MergeOrdersHandler::class)((string) $order->id(), (string) $late->id());
        $this->clear();

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        self::assertSame(18, $this->product($hoodie)->onHand);
        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(19, $this->product($hoodie)->onHand);
    }

    public function testCancellingAReturnMovedWithItsVariantAfterAnInventoryLeavesTheCount(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 4)]);
        self::getContainer()->get(RefundOrderHandler::class)((string) $order->id());
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 10)]));
        $this->clear();

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(10, $this->product($hoodie)->onHand);
    }

    public function testDeletingAnOrderThatExplainedAnInventoryGapFlagsTheGapAgain(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 5)]));
        $late = $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 2)]);
        $this->clear();
        self::assertSame([5, 1], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $late->id());
        $this->clear();

        self::assertSame([5, 3], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);
    }

    public function testDeletingAnOrderThatExplainedAClassedGapReopensItsUnits(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        $checkId = (string) self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 5)]));
        $late = $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(DismissDiscrepancyHandler::class)($checkId, $this->checks()[0]->lines[0]['id']);
        $this->clear();
        self::assertSame([5, 0], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $late->id());
        $this->clear();

        self::assertSame([5, 2, true], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits, $this->checks()[0]->lines[0]['dismissed']]);
    }

    public function testDeletingAnOrderThatShapedAnInventoryGapChangesWhatLaterOrdersExplained(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $early = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 8)]));
        $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 1)]);
        $this->clear();
        self::assertSame([7, 0], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $early->id());
        $this->clear();

        self::assertSame([8, 1], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits], 'ten units, counted eight: two missing, one explained by the later order');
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

    public function testDeletingAnOrderCountedThenMovedOntoAnotherCountedItemGivesItsUnitBack(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 1)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($hoodie, 'M', 1)]));
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        self::assertSame(0, $this->product($hoodie)->onHand);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(1, $this->product($hoodie)->onHand);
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

    public function testAStockCheckFlagsMissingUnitsUntilTheMissingOrderIsAdded(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);

        $checkId = (string) self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 5)]));
        $this->clear();

        $check = $this->checks()[0];
        self::assertSame(3, $check->unexplainedUnits);
        self::assertSame(1_200, $check->missedSales);
        self::assertSame(5, $this->product($this->sticker)->onHand);
        self::assertSame(3, $this->event()->unexplainedUnits);

        $late = $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 2)]);
        $this->clear();

        self::assertSame(5, $this->product($this->sticker)->onHand, 'the check already removed those units');
        self::assertSame(200, self::getContainer()->get(GetOrderHandler::class)((string) $late->id())->costOfGoods);
        self::assertSame(1, $this->checks()[0]->unexplainedUnits);

        self::getContainer()->get(DismissDiscrepancyHandler::class)($checkId, $this->checks()[0]->lines[0]['id']);
        $this->clear();

        self::assertSame(0, $this->event()->unexplainedUnits);
        self::assertTrue($this->checks()[0]->lines[0]['dismissed']);
    }

    public function testSuppliesMissingAtTheInventoryAreConsumedByTheEvent(): void
    {
        $flyer = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Flyer', 0, typeId: (string) self::getContainer()->get(CreateProductTypeHandler::class)('Papeterie')->id(), kind: ProductKind::Supply));
        $this->restock($flyer, null, 100, 1_000);
        $this->restock($this->sticker, null, 10, 1_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);

        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($flyer, null, 70), new CountedItem($this->sticker, null, 8)]));
        $this->clear();

        $line = array_values(array_filter($this->checks()[0]->lines, static fn (array $line): bool => $line['supply']))[0];
        self::assertSame([0, 30, 300], [$line['unexplained'], $line['consumed'], $line['consumedCost']]);
        self::assertSame(0, $this->event()->unexplainedUnits);
        $report = self::getContainer()->get(GetEventReportHandler::class)($this->eventId);
        self::assertSame(300, $report->total['consumedSupplies']);
        self::assertSame($report->total['turnover'] - $report->total['costOfGoods'] - 300 - $report->total['urssaf'], $report->total['result']);
        self::assertSame($report->total['result'], $this->event()->result);
    }

    public function testStockSheetListsEverySellableItemWithWhatTheEventSold(): void
    {
        $this->restock($this->tshirt, 'S', 4, 3_600);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 1)]);

        $sheet = self::getContainer()->get(GetStockSheetHandler::class)($this->eventId);

        $small = array_values(array_filter($sheet, static fn ($line): bool => 'S' === $line->variant))[0];
        self::assertSame(3, $small->onHand);
        self::assertSame(1, $small->soldAtEvent);
        self::assertCount(3, $sheet);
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

    public function testAnInventoryLineFollowsItsItemWhenItIsMovedSoTheNextOrderExplainsTheGap(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 5)]));
        $this->clear();

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        $this->place('2026-07-11 18:00', [new RequestedLine($hoodie, 'M', 2)]);
        $this->clear();

        $line = $this->checks()[0]->lines[0];
        self::assertSame(1, $this->checks()[0]->unexplainedUnits);
        self::assertSame('Hoodie — M', $line['label']);
        self::assertSame(5, $this->product($hoodie)->onHand);
    }

    public function testAMovedInventoryLineSharesTheEventWithTheTargetsOwnLineAndAFullReleaseGivesBothBack(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->restock($hoodie, 'M', 10, 9_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 3), new RequestedLine($hoodie, 'M', 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 4), new CountedItem($hoodie, 'M', 6)]));
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        $late = $this->place('2026-07-11 18:00', [new RequestedLine($hoodie, 'M', 4)]);
        $this->clear();
        self::assertSame(1, $this->checks()[0]->unexplainedUnits);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $late->id());
        $this->clear();

        self::assertSame(5, $this->checks()[0]->unexplainedUnits);
        self::assertSame(10, $this->product($hoodie)->onHand);
    }

    #[DataProvider('countingOrders')]
    public function testAnInventoryCountingBothMovedItemsIsNotExplainedByTheOrdersTakenOnTheOtherItem(bool $shirtFirst): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->restock($hoodie, 'M', 10, 9_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 3), new RequestedLine($hoodie, 'M', 6)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, $shirtFirst ? [new CountedItem($this->tshirt, 'S', 5), new CountedItem($hoodie, 'M', 3)] : [new CountedItem($hoodie, 'M', 3), new CountedItem($this->tshirt, 'S', 5)]));
        $hoodies = $this->place('2026-07-11 15:00', [new RequestedLine($hoodie, 'M', 1)]);
        $this->place('2026-07-11 16:00', [new RequestedLine($this->tshirt, 'S', 2)]);
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        self::getContainer()->get(DeleteOrderHandler::class)((string) $hoodies->id());
        $this->clear();

        self::assertEquals([4 => 1, 7 => 0], array_column($this->checks()[0]->lines, 'unexplained', 'expected'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function countingOrders(): iterable
    {
        yield 'shirt counted first' => [true];
        yield 'hoodie counted first' => [false];
    }

    public function testADismissedInventoryLineIsMovedWithItsItem(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 5)]));
        $this->clear();
        self::getContainer()->get(DismissDiscrepancyHandler::class)($this->checks()[0]->id, $this->checks()[0]->lines[0]['id']);
        $this->clear();

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        $line = $this->checks()[0]->lines[0];
        self::assertSame(['Hoodie — M', true], [$line['label'], $line['dismissed']]);
    }

    public function testMovingAVariantMovesItsStock(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 4, 3_600);
        $this->restock($hoodie, 'M', 1, 1_500);

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        self::assertSame([['variant' => 'M', 'onHand' => 5, 'low' => true, 'negative' => false]], $this->product($hoodie)->stock);
        self::assertSame(0, $this->product($this->tshirt)->onHand);
    }

    public function testRemovingAVariantForgetsItsStock(): void
    {
        $this->restock($this->tshirt, 'S', 4, 3_600);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($this->tshirt, 'T-shirt', 2_000, ['M']));
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($this->tshirt, 'T-shirt', 2_000, ['S', 'M']));
        $this->clear();

        self::assertSame(0, $this->product($this->tshirt)->onHand);
    }

    public function testAUniqueProductGivenVariantsKeepsItsStockOnTheFirstOne(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($this->sticker, 'Sticker', 400, ['M', 'S'], lowStockThreshold: 5));
        $this->clear();

        self::assertSame([
            ['variant' => 'M', 'onHand' => 10, 'low' => false, 'negative' => false],
            ['variant' => 'S', 'onHand' => 0, 'low' => true, 'negative' => false],
        ], $this->product($this->sticker)->stock);
        self::assertSame(100, $this->product($this->sticker)->stockUnitCost);
    }

    public function testAProductLosingAllItsVariantsKeepsTheirStock(): void
    {
        $tote = (string) self::getContainer()->get(CreateProductTypeHandler::class)('Tote')->id();
        $this->restock($this->tshirt, 'S', 4, 3_600);
        $this->restock($this->tshirt, 'M', 2, 1_800);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($this->tshirt, 'T-shirt', 2_000, [], $tote));
        $this->clear();

        self::assertSame([['variant' => null, 'onHand' => 6, 'low' => true, 'negative' => false]], $this->product($this->tshirt)->stock);
    }

    public function testStockBelongsToTheWorkspace(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);

        self::actAsMemberOf('Autre atelier');

        $this->expectException(NotFound::class);
        self::getContainer()->get(GetProductStockHandler::class)($this->sticker);
    }

    public function testDeletingAnOrderAfterAMoveIgnoresTheOrdersTakenOnTheTargetBeforeIt(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 7)]));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 6)]));
        $this->place('2026-07-10 15:00', [new RequestedLine($hoodie, 'M', 4)]);
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        $late = $this->place('2026-07-11 18:00', [new RequestedLine($hoodie, 'M', 4)]);
        $this->clear();

        self::getContainer()->get(DeleteOrderHandler::class)((string) $late->id());
        $this->clear();

        self::assertSame(2, $this->product($hoodie)->onHand);
        self::assertSame([0, 1], array_map(static fn ($check): int => $check->unexplainedUnits, $this->checks()));
    }

    public function testMergingParcelsAfterAMoveKeepsTheMovedUnits(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $supplierId = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $first = $this->receivedParcel($supplierId, [new PurchaseLine($this->sticker, null, 7, 700), new PurchaseLine($this->tshirt, 'S', 2, 1_800)]);
        $second = $this->receivedParcel($supplierId, [new PurchaseLine($this->sticker, null, 1, 100)]);
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        self::getContainer()->get(MergeSupplierOrdersHandler::class)($first, $second);
        $this->clear();

        self::assertSame([2, 8], [$this->product($hoodie)->onHand, $this->product($this->sticker)->onHand]);
    }

    public function testMergingParcelsAfterAMoveOntoAnItemOfTheSameParcelAddsTheUnits(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $supplierId = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $first = $this->receivedParcel($supplierId, [new PurchaseLine($hoodie, 'M', 3, 3_000), new PurchaseLine($this->tshirt, 'S', 2, 1_800)]);
        $second = $this->receivedParcel($supplierId, [new PurchaseLine($this->sticker, null, 1, 100)]);
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        self::getContainer()->get(MergeSupplierOrdersHandler::class)($first, $second);
        $this->clear();

        self::assertSame(5, $this->product($hoodie)->onHand);
        $lines = self::getContainer()->get(GetSupplierOrderHandler::class)($first)->lines;
        self::assertSame([['Hoodie — M', 5, 4_800], ['Sticker', 1, 100]], array_map(static fn (array $line): array => [$line['label'], $line['orderedQuantity'], $line['totalPrice']], $lines));
    }

    /**
     * @param list<PurchaseLine> $lines
     */
    private function receivedParcel(string $supplierId, array $lines): string
    {
        $orderId = (string) self::getContainer()->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplierId, new \DateTimeImmutable('2026-07-01'), $lines));
        $received = [];
        foreach (self::getContainer()->get(GetSupplierOrderHandler::class)($orderId)->lines as $line) {
            $received[$line['id']] = $line['orderedQuantity'];
        }
        self::getContainer()->get(ReceiveSupplierOrderHandler::class)($orderId, $received);

        return $orderId;
    }

    private function restock(string $productId, ?string $variant, int $quantity, int $totalPaid): void
    {
        self::getContainer()->get(RestockHandler::class)(new Restock($productId, $variant, $quantity, $totalPaid));
    }

    /**
     * @param list<RequestedLine> $lines
     */
    private function place(string $placedAt, array $lines): Order
    {
        return self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable($placedAt, new \DateTimeZone('Europe/Paris')), $lines));
    }

    private function product(string $id): ProductView
    {
        return array_values(array_filter(self::getContainer()->get(ListProductsHandler::class)(), static fn (ProductView $view): bool => $view->id === $id))[0];
    }

    private function event(): EventSummaryView
    {
        return array_values(array_filter(self::getContainer()->get(ListEventsHandler::class)(), fn (EventSummaryView $view): bool => $view->id === $this->eventId))[0];
    }

    /**
     * @return list<\App\Stock\Application\ListStockChecks\StockCheckView>
     */
    private function checks(): array
    {
        return self::getContainer()->get(ListStockChecksHandler::class)($this->eventId);
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
