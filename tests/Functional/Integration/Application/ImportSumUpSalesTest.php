<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Domain\EventStatus;
use App\Integration\Application\Exception\ServiceNotAdded;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\UnreadableSale;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\GetOrder\OrderView;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\ListOrders\OrderSummaryView;
use App\Order\Application\MergeOrders\MergeOrdersHandler;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Domain\PaymentMethod;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\Money;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\ImportsSumUpSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportSumUpSalesTest extends KernelTestCase
{
    use ImportsSumUpSales;

    public function testAnImportedOrderCanBeRefundedHere(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $this->import();
        $id = self::getContainer()->get(ListOrdersHandler::class)()[0]->id;

        self::getContainer()->get(RefundOrderHandler::class)($id);

        $order = self::getContainer()->get(GetOrderHandler::class)($id);
        self::assertNull($order->refundAtSource);
        self::assertNotNull($order->refundedAt);
    }

    public function testRequiresSumUpToBeAddedToTheWorkspace(): void
    {
        self::actAsMemberOf('Sans SumUp');

        $this->expectExceptionObject(new ServiceNotAdded('SumUp'));
        $this->import();
    }

    public function testASaleNeverJoinsAnUnconfirmedEvent(): void
    {
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Peut-être', 'Lille', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15'), status: EventStatus::Applied));

        self::assertSame(0, $this->import()->ordersImported);

        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $this->import();

        self::assertSame(['Salon de printemps'], array_values(array_unique(array_column(self::ordersBySale(), 'eventName'))));
    }

    public function testImportsProductsAndOrdersLinkedToEvents(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');

        $report = $this->import();

        self::assertSame(3, $report->productsCreated, 'Sticker Mousse, Tote bag, Print A4 (Fougère)');
        self::assertSame(3, $report->ordersImported);
        self::assertSame(0, $report->ordersAlreadyImported);

        $orders = self::getContainer()->get(ListOrdersHandler::class)();
        self::assertSame([['TFAKE0002'], ['TFAKE0006'], ['TFAKE0001']], array_column($orders, 'externalReferences'));
        self::assertStringStartsWith('CMD-20300315-', $orders[0]->reference);
        self::assertSame(['sumup', 'sumup', 'sumup'], array_column($orders, 'source'));
        self::assertSame(['cash', 'card', 'card'], array_column($orders, 'paymentMethod'));
        self::assertSame(1_000, $orders[2]->total, 'amount charged by SumUp');
        self::assertSame(200, $orders[2]->discountTotal, 'SumUp discount kept');

        $products = self::getContainer()->get(ListProductsHandler::class)();
        $index = array_search('Sticker Mousse', array_column($products, 'name'), true);
        self::assertIsInt($index);
        $sticker = $products[$index];
        self::assertSame(400, $sticker->sellingPrice);
        self::assertSame(0, $sticker->buyingPrice);
        self::assertSame('MIS-STI', $sticker->reference);
        self::assertSame('Miscellaneous', $sticker->categoryName);
        self::assertSame('Sticker Mousse', $sticker->displayName, 'the miscellaneous type does not prefix names');
    }

    public function testOnlinePaymentsAreNeitherImportedNorReported(): void
    {
        $withoutEvent = $this->import();

        self::assertSame([0, 5, 0], [$withoutEvent->ordersImported, $withoutEvent->ordersWithoutEvent, $withoutEvent->salesWithoutItems]);

        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $report = $this->import();

        self::assertSame([3, 2, 0, 0], [$report->ordersImported, $report->ordersWithoutEvent, $report->salesWithoutItems, $report->ordersWaitingForItems]);
        self::assertSame(['TFAKE0002', 'TFAKE0006', 'TFAKE0001'], array_keys(self::ordersBySale()));
        self::assertNotContains('Carnet Lichen', array_column(self::getContainer()->get(ListProductsHandler::class)(), 'name'));
    }

    public function testAnOrderWhoseSaleSumUpNoLongerReturnsIsLeftAsItWas(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, 'sumup');
        $carnet = (string) self::createProduct('Carnet', 1_200, 300);
        self::getContainer()->get(RestockHandler::class)(new Restock($carnet, null, 5, 300));
        $sale = static fn (string $code, ?int $fee): ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_200), [ExternalSales::line('Carnet', Money::cents(1_200), 1)], PaymentMethod::Card, null === $fee ? null : Money::cents($fee));
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([$sale('TX-WEB-PAID', 23), $sale('TX-WEB-PENDING', null), $sale('TX-STAND', 21)]);
        $this->import();
        $orders = static fn (): array => array_map(static fn (OrderSummaryView $order): OrderView => self::getContainer()->get(GetOrderHandler::class)($order->id), self::ordersBySale());
        $before = $orders();

        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([$sale('TX-STAND', 21)]);
        $report = $this->import();

        self::assertSame([0, 1, 0, 0], [$report->ordersImported, $report->ordersAlreadyImported, $report->ordersCancelled, $report->feesUpdated]);
        self::assertEquals($before, $orders());
        self::assertSame([false, false], [$before['TX-WEB-PAID']->cancelled, $before['TX-WEB-PENDING']->cancelled]);
        self::assertSame([['label' => 'SumUp fees', 'amount' => 23]], $before['TX-WEB-PAID']->charges);
        self::assertSame(2, array_column(self::getContainer()->get(ListProductsHandler::class)(), 'onHand', 'name')['Carnet']);
    }

    public function testReimportDoesNotDuplicateAndPicksUpNewlyCoveredOrders(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $this->import();

        $this->scheduleEvent('Marché', '2030-03-21', '2030-03-21');
        $report = $this->import();

        self::assertSame(0, $report->productsCreated);
        self::assertSame(1, $report->ordersImported);
        self::assertSame(3, $report->ordersAlreadyImported);
        self::assertSame(['2030-03-23'], $report->datesWithoutEvent);
        self::assertCount(4, self::getContainer()->get(ListOrdersHandler::class)());
    }

    public function testAnImportWithNothingNewCallsSumUpOnce(): void
    {
        $this->scheduleEvent('Hiver', '2030-01-01', '2030-01-01');
        self::createProduct('Badge', 1_000, 50);
        $gateway = self::getContainer()->get(FakeSumUpGateway::class);
        $gateway->willReturn([ExternalSales::sumUp('TX-A', new \DateTimeImmutable('2030-01-01T12:00:00Z'), Money::cents(1_000), [ExternalSales::line('Badge', Money::cents(1_000), 1)])]);
        $this->import();
        $callsBefore = $gateway->calls();

        $report = $this->import();

        self::assertSame([0, 1], [$report->ordersImported, $report->ordersAlreadyImported]);
        self::assertLessThanOrEqual(1, $gateway->calls() - $callsBefore);
    }

    public function testTwoSalesMergedIntoOneOrderAreNotImportedAgain(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::createProduct('Zine', 1_000);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-CARD', new \DateTimeImmutable('2030-03-14T12:01:00Z'), Money::cents(1_000), [ExternalSales::line('Zine', Money::cents(1_000), 1)]),
            ExternalSales::sumUp('TX-CASH', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_000), [ExternalSales::line('Zine', Money::cents(1_000), 1)]),
        ]);
        $this->import();
        $orders = self::ordersBySale();

        self::getContainer()->get(MergeOrdersHandler::class)($orders['TX-CARD']->id, $orders['TX-CASH']->id);
        $report = $this->import();

        self::assertSame([0, 2], [$report->ordersImported, $report->ordersAlreadyImported]);
        $merged = self::getContainer()->get(ListOrdersHandler::class)();
        self::assertCount(1, $merged);
        self::assertSame([$orders['TX-CARD']->reference, ['TX-CASH', 'TX-CARD'], 2, 2_000], [$merged[0]->reference, $merged[0]->externalReferences, $merged[0]->itemCount, $merged[0]->total]);
    }

    public function testASaleWithoutItemsIsReportedButNeverImported(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-EMPTY', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(500), []),
            ExternalSales::sumUp('TX-STICKER', new \DateTimeImmutable('2030-03-14T13:00:00Z'), Money::cents(400), [ExternalSales::line('Sticker', Money::cents(400), 1)]),
        ]);

        $first = $this->import();
        $again = $this->import();

        self::assertSame([1, 1], [$first->salesWithoutItems, $first->ordersImported]);
        self::assertSame([1, 0, 1], [$again->salesWithoutItems, $again->ordersImported, $again->ordersAlreadyImported]);
        self::assertSame(['TX-STICKER'], array_keys(self::ordersBySale()));
    }

    public function testASaleMissingDataIsSkippedAndReportedWhileTheOthersAreImported(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::createProduct('Mousse', 400);
        $good = static fn (string $code): ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(400), [ExternalSales::line('Mousse', Money::cents(400))]);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([$good('TX-GOOD-1'), new UnreadableSale('TX-BAD'), new UnreadableSale(''), $good('TX-GOOD-2')]);

        $report = $this->import();

        self::assertSame([2, 2, ['TX-BAD']], [$report->ordersImported, $report->salesUnreadable, $report->unreadableReferences]);
        self::assertSame(['TX-GOOD-2', 'TX-GOOD-1'], array_merge(...array_column(self::getContainer()->get(ListOrdersHandler::class)(), 'externalReferences')));
    }
}
