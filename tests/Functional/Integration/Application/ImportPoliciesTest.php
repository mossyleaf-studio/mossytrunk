<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportReport;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Application\LinkExternalItem\LinkExternalItemHandler;
use App\Integration\Application\ListExternalItems\ListExternalItemsHandler;
use App\Integration\Application\MarkExternalItemOutsideCatalogue\MarkExternalItemOutsideCatalogueHandler;
use App\Integration\Domain\SalesContext;
use App\Integration\Domain\UnknownItems;
use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;

final class ImportPoliciesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('en');
        self::actAsMemberOf();
    }

    public function testOnlineSumUpSalesHaveNoEventAndKeepSumUpsDiscount(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test'], SalesContext::Online);
        self::createProduct('Mousse', 400);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-ONLINE', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_000), [ExternalSales::line('Mousse', Money::cents(400), 3)]),
        ]);

        $report = $this->import('sumup');

        self::assertSame([1, 0], [$report->ordersImported, $report->ordersWithoutEvent]);
        $order = self::getContainer()->get(ListOrdersHandler::class)()[0];
        self::assertNull($order->eventId);
        self::assertSame([['label' => 'SumUp discount', 'amount' => 200, 'ruleId' => null]], self::getContainer()->get(GetOrderHandler::class)($order->id)->discounts);
    }

    public function testSumUpLinesCanWaitToBeLinkedByHandInsteadOfCreatingProducts(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test'], unknownItems: UnknownItems::LinkByHand);
        $this->scheduleEvent('2030-03-14', '2030-03-15');
        $moss = self::createProduct('Sticker mousse', 400);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-MOSS', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(400), [ExternalSales::line('Stk Mousse', Money::cents(400))]),
        ]);

        $first = $this->import('sumup');

        self::assertSame([0, 0, 1, 1], [$first->ordersImported, $first->productsCreated, $first->ordersWaitingForItems, $first->itemsToLink]);
        $item = self::getContainer()->get(ListExternalItemsHandler::class)('sumup')[0];
        self::assertSame('Stk Mousse', $item->label);
        self::getContainer()->get(LinkExternalItemHandler::class)('sumup', $item->id, [new RequestedLine($moss, null, 1)]);

        $second = $this->import('sumup');

        self::assertSame([1, 0], [$second->ordersImported, $second->itemsToLink]);
        self::assertCount(1, self::getContainer()->get(ListProductsHandler::class)());
    }

    public function testAWaitingItemMarkedOutsideTheCatalogueIsSoldAsSuchByTheNextImportsWithoutProductStockOrCost(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test'], unknownItems: UnknownItems::LinkByHand);
        $this->scheduleEvent('2030-03-14', '2030-03-15');
        $sale = static fn (string $code): \App\Integration\Application\ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_000), [ExternalSales::line('Tasse du voisin', Money::cents(500), 2, variant: 'Bleue')]);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([$sale('TX-1')]);

        $first = $this->import('sumup');
        self::getContainer()->get(MarkExternalItemOutsideCatalogueHandler::class)('sumup', self::getContainer()->get(ListExternalItemsHandler::class)('sumup')[0]->id);
        $second = $this->import('sumup');
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([$sale('TX-1'), $sale('TX-2')]);
        $third = $this->import('sumup');

        self::assertSame([0, 1], [$first->ordersImported, $first->itemsToLink]);
        self::assertSame([1, 0, 0, 0], [$second->ordersImported, $second->itemsToLink, $second->linksDropped, $second->productsCreated]);
        self::assertSame([1, 0], [$third->ordersImported, $third->itemsToLink]);
        self::assertSame([], self::getContainer()->get(ListProductsHandler::class)());
        $orders = self::getContainer()->get(ListOrdersHandler::class)();
        self::assertCount(2, $orders);
        foreach ($orders as $order) {
            self::assertSame([0, 0, 1_000], [$order->unidentifiedLines, $order->unknownCosts, $order->total]);
            $line = self::getContainer()->get(GetOrderHandler::class)($order->id)->lines[0];
            self::assertSame([null, 'Tasse du voisin — Bleue', 2, 500, 0, true], [$line['productId'], $line['label'], $line['quantity'], $line['unitPrice'], $line['cost'], $line['outsideCatalogue']]);
        }
    }

    public function testAnItemOutsideTheCatalogueIgnoresTheMatchingProductAndFollowsALaterLinkAndBack(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test'], unknownItems: UnknownItems::CreateProduct);
        $this->scheduleEvent('2030-03-14', '2030-03-15');
        $moss = self::createProduct('Stk Mousse', 400);
        $sale = static fn (string $code): \App\Integration\Application\ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(400), [ExternalSales::line('Stk Mousse', Money::cents(400))]);
        $gateway = self::getContainer()->get(FakeSumUpGateway::class);
        $items = self::getContainer()->get(ListExternalItemsHandler::class);
        $gateway->willReturn([$sale('TX-1')]);
        $this->import('sumup');

        self::getContainer()->get(MarkExternalItemOutsideCatalogueHandler::class)('sumup', $items('sumup')[0]->id);
        $gateway->willReturn([$sale('TX-1'), $sale('TX-2')]);
        $this->import('sumup');
        self::getContainer()->get(LinkExternalItemHandler::class)('sumup', $items('sumup')[0]->id, [new RequestedLine($moss, null, 1)]);
        $gateway->willReturn([$sale('TX-1'), $sale('TX-2'), $sale('TX-3')]);
        $this->import('sumup');
        self::getContainer()->get(MarkExternalItemOutsideCatalogueHandler::class)('sumup', $items('sumup')[0]->id);
        $gateway->willReturn([$sale('TX-1'), $sale('TX-2'), $sale('TX-3'), $sale('TX-4')]);
        $this->import('sumup');

        self::assertCount(1, self::getContainer()->get(ListProductsHandler::class)());
        $orders = self::getContainer()->get(ListOrdersHandler::class)();
        $outside = array_map(static fn ($order): bool => self::getContainer()->get(GetOrderHandler::class)($order->id)->lines[0]['outsideCatalogue'], $orders);
        sort($outside);
        self::assertSame([false, false, true, true], $outside);
    }

    public function testAnItemNameLongerThanTheColumnIsImportedOutsideTheCatalogueWithoutError(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test'], unknownItems: UnknownItems::LinkByHand);
        $this->scheduleEvent('2030-03-14', '2030-03-15');
        $name = str_repeat('é', 300);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-1', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(500), [ExternalSales::line($name, Money::cents(500))]),
        ]);
        $this->import('sumup');
        self::getContainer()->get(MarkExternalItemOutsideCatalogueHandler::class)('sumup', self::getContainer()->get(ListExternalItemsHandler::class)('sumup')[0]->id);

        $report = $this->import('sumup');

        self::assertSame(1, $report->ordersImported);
        $order = self::getContainer()->get(ListOrdersHandler::class)()[0];
        self::assertSame(str_repeat('é', 255), self::getContainer()->get(GetOrderHandler::class)($order->id)->lines[0]['label']);
    }

    public function testEtsySalesCanCreateTheMissingProductsAtTheEtsyPrice(): void
    {
        ExternalSales::connectEtsy(self::getContainer(), unknownItems: UnknownItems::CreateProduct);
        self::getContainer()->get(FakeEtsyGateway::class)->willReturn([
            ExternalSales::etsy('9001', new \DateTimeImmutable('2030-01-01T10:00:00Z'), [ExternalSales::listing('77', 'Carnet lichen', 1_250, 2)]),
        ]);

        $report = $this->import('etsy');

        self::assertSame([1, 1], [$report->ordersImported, $report->productsCreated]);
        self::assertSame([['Carnet lichen', 1_250]], array_map(static fn ($product): array => [$product->name, $product->sellingPrice], self::getContainer()->get(ListProductsHandler::class)()));
    }

    public function testEtsySalesAtAnEventNeedTheEventToExist(): void
    {
        ExternalSales::connectEtsy(self::getContainer(), SalesContext::AtEvent);
        self::createProduct('Carnet', 1_250);
        self::getContainer()->get(FakeEtsyGateway::class)->willReturn([
            ExternalSales::etsy('9002', new \DateTimeImmutable('2030-01-01T10:00:00Z'), [ExternalSales::listing('78', 'Carnet', 1_250)]),
        ]);

        $report = $this->import('etsy');

        self::assertSame([0, 1, ['2030-01-01']], [$report->ordersImported, $report->ordersWithoutEvent, $report->datesWithoutEvent]);
    }

    public function testEtsyMatchesTheSkuBeforeTheTitle(): void
    {
        ExternalSales::connectEtsy(self::getContainer());
        self::createProduct('Carnet', 1_250);
        $reference = self::getContainer()->get(ListProductsHandler::class)()[0]->reference;
        self::getContainer()->get(FakeEtsyGateway::class)->willReturn([
            ExternalSales::etsy('9003', new \DateTimeImmutable('2030-01-01T10:00:00Z'), [ExternalSales::listing('79', 'Joli carnet fait main', 1_300, sku: $reference)]),
        ]);

        self::assertSame(1, $this->import('etsy')->ordersImported);
        self::assertSame(1_300, self::getContainer()->get(ListOrdersHandler::class)()[0]->total, 'sold at the Etsy price');
    }

    public function testTooLongProductAndCategoryNamesAreCutAndFoundAgain(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test'], SalesContext::Online, UnknownItems::CreateProduct);
        $lines = [
            ExternalSales::line(str_repeat('é', 300), Money::cents(500)),
            ExternalSales::line('Carte', Money::cents(500), category: str_repeat('c', 101)),
        ];
        $sale = static fn (string $code): \App\Integration\Application\ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_000), $lines);
        $gateway = self::getContainer()->get(FakeSumUpGateway::class);
        $gateway->willReturn([$sale('TX-1')]);

        $first = $this->import('sumup');
        $gateway->willReturn([$sale('TX-1'), $sale('TX-2')]);
        $second = $this->import('sumup');

        self::assertSame([1, 2, 1, 0], [$first->ordersImported, $first->productsCreated, $second->ordersImported, $second->productsCreated]);
        $products = self::getContainer()->get(ListProductsHandler::class)();
        self::assertCount(2, $products);
        self::assertContains(str_repeat('é', 255), array_map(static fn ($product): string => $product->name, $products));
        self::assertContains(str_repeat('c', 100), array_map(static fn ($product): string => $product->categoryName, $products));
    }

    private function import(string $service): ImportReport
    {
        $report = self::getContainer()->get(ImportSalesHandler::class)($service);
        self::getContainer()->get('doctrine')->getManager()->clear();

        return $report;
    }

    private function scheduleEvent(string $start, string $end): void
    {
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable($start), new \DateTimeImmutable($end)));
    }
}
