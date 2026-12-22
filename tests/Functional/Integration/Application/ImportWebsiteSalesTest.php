<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ExternalLine;
use App\Integration\Application\ImportSales\ImportReport;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Application\LinkExternalItem\LinkExternalItemHandler;
use App\Integration\Application\ListExternalItems\ListExternalItemsHandler;
use App\Integration\Application\RemoveConnection\RemoveConnectionHandler;
use App\Integration\Application\UnreadableSale;
use App\Integration\Domain\UnknownItems;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\GetOrder\OrderView;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\ListOrders\OrderSummaryView;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Exception\OrderAlreadyRefunded;
use App\Order\Domain\Exception\OrderRefundedAtSource;
use App\Order\Domain\ImportedOrders;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Sales\Application\AddChannelCost\AddChannelCostHandler;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\ChannelCostKind;
use App\Stock\Application\GetProductStock\GetProductStockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;

final class ImportWebsiteSalesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private const string PAID = 'ML-7K2P-9QXA';
    private const string CANCELLED = 'ML-3D8H-4TNC';

    private string $sticker;
    private string $print;

    protected function setUp(): void
    {
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('en');
        self::actAsMemberOf();
        $types = self::getContainer()->get(CreateProductTypeHandler::class);
        $this->sticker = self::createProduct('Mousse', 400, 60, typeId: (string) $types('Sticker')->id(), reference: 'WEB-STICKER');
        $this->print = self::createProduct('Forêt', 1_800, 300, ['A4', 'A3'], (string) $types('Print')->id(), reference: 'WEB-PRINT');
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'website', ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']);
    }

    public function testTheSkuPicksTheProductAndItsVariantAndShippingIsPartOfTheTotal(): void
    {
        $report = $this->import();

        self::assertSame(['website', 'Website', 2, 0, 0, 0], [$report->service, $report->label, $report->ordersImported, $report->ordersWaitingForItems, $report->itemsToLink, $report->productsCreated]);
        $order = $this->order(self::PAID);
        self::assertSame(['website', 'Website', null, 'card'], [$order->source, $order->sourceLabel, $order->event, $order->paymentMethod]);
        self::assertSame(
            [[$this->sticker, 'Sticker Mousse', 2, 400], [$this->print, 'Print Forêt — A4', 1, 1_800]],
            array_map(static fn (array $line): array => [$line['productId'], $line['label'], $line['quantity'], $line['unitPrice']], $order->lines),
        );
        self::assertSame([2_600, 0, 450, 3_050], [$order->subtotal, $order->discountTotal, $order->shipping, $order->total]);
        self::assertSame([], $order->charges, 'the site reports no fee');
        self::assertSame([['A4', -1]], $this->stockOf($this->print));
    }

    public function testACancelledOrderGivesItsUnitsBack(): void
    {
        $this->import();

        $cancelled = $this->summary(self::CANCELLED);
        self::assertSame([true, true, 650], [$cancelled->cancelled, null !== $cancelled->refundedAt, $cancelled->total]);
        self::assertSame([[null, -2]], $this->stockOf($this->sticker), 'only the two stickers of the paid order are gone');
    }

    public function testAnOrderOfTheSiteIsNotRefundedHere(): void
    {
        $this->import();
        $before = $this->order(self::PAID);
        self::assertSame(['url' => 'https://shop.example/admin/orders'], $before->refundAtSource);

        try {
            self::getContainer()->get(RefundOrderHandler::class)($before->id);
            self::fail('The site\'s order was refunded here.');
        } catch (OrderRefundedAtSource $refused) {
            self::assertSame('order.refunded_at_source', $refused->getMessage());
        }

        self::assertEquals($before, $this->order(self::PAID));
        self::assertSame([['A4', -1]], $this->stockOf($this->print));
    }

    public function testAnOrderOfARemovedSiteIsStillNotRefundedAndHasNoAdminLink(): void
    {
        $this->import();
        self::getContainer()->get(RemoveConnectionHandler::class)('website');
        $order = $this->order(self::PAID);
        self::assertSame(['url' => null], $order->refundAtSource);

        $this->expectException(OrderRefundedAtSource::class);

        self::getContainer()->get(RefundOrderHandler::class)($order->id);
    }

    public function testACancelledOrderOfTheSiteIsStillToldItIsAlreadyRefunded(): void
    {
        $this->import();

        $this->expectException(OrderAlreadyRefunded::class);

        self::getContainer()->get(RefundOrderHandler::class)($this->summary(self::CANCELLED)->id);
    }

    public function testAnUnknownSkuWaitsToBeLinkedAndCreatesNoProduct(): void
    {
        $products = \count(self::getContainer()->get(ListProductsHandler::class)());
        self::getContainer()->get(FakeWebsiteGateway::class)->willReturn([
            ExternalSales::website('ML-0000-0001', new \DateTimeImmutable('2030-02-06T10:00:00+01:00'), [ExternalSales::listing('WEB-GONE', 'Carnet Lichen', 1_200, sku: 'WEB-GONE')]),
        ]);

        $report = $this->import();

        self::assertSame([0, 1, 1, 0], [$report->ordersImported, $report->ordersWaitingForItems, $report->itemsToLink, $report->productsCreated]);
        $item = self::getContainer()->get(ListExternalItemsHandler::class)('website')[0];
        self::assertSame(['WEB-GONE', 'Carnet Lichen', []], [$item->externalRef, $item->label, $item->components]);
        self::assertCount($products, self::getContainer()->get(ListProductsHandler::class)());
    }

    public function testTheCostOfTheLinkedOnlineChannelIsTheOnlyChargeOnTheOrder(): void
    {
        $channel = (string) self::getContainer()->get(CreateChannelHandler::class)('Boutique du site', ChannelKind::Online, 'website');
        self::getContainer()->get(AddChannelCostHandler::class)($channel, 'Online payment', ChannelCostKind::Percent, 250);

        $this->import();

        $order = $this->order(self::PAID);
        self::assertSame('Boutique du site', $order->channelName);
        self::assertSame([['label' => 'Online payment', 'amount' => 76]], $order->charges);
    }

    public function testASecondImportSkipsEverythingAndCallsTheSiteOnce(): void
    {
        $gateway = self::getContainer()->get(FakeWebsiteGateway::class);
        $this->import();
        $callsBefore = $gateway->calls();

        $second = $this->import();

        self::assertSame([0, 2, 0, 0], [$second->ordersImported, $second->ordersAlreadyImported, $second->feesUpdated, $second->ordersCancelled]);
        self::assertLessThanOrEqual(1, $gateway->calls() - $callsBefore);
        self::assertSame([], self::getContainer()->get(ImportedOrders::class)->awaitingSaleFees('website'), 'a zero fee is a known fee: nothing is read again');
        self::assertCount(2, $this->imported());
    }

    public function testTheReportNamesTheOrdersThatTookNoStock(): void
    {
        $this->sell(ExternalSales::listing('WEB-STICKER', 'Mousse', 400, sku: 'WEB-STICKER'));
        $this->import();
        $placedAt = new \DateTimeImmutable('2030-02-06T10:00:00+01:00');
        $unknown = [ExternalSales::listing('WEB-GONE', 'Carnet Lichen', 1_200, sku: 'WEB-GONE')];
        self::getContainer()->get(FakeWebsiteGateway::class)->willReturn([
            ExternalSales::website('ML-WAITING', $placedAt, $unknown),
            ExternalSales::website('ML-CANCELLED', $placedAt, $unknown, cancelledAt: $placedAt),
            new UnreadableSale('ML-0000-0001'), new UnreadableSale('ML-UNREADABLE'), new UnreadableSale(''),
        ]);

        $report = $this->import();

        self::assertSame([['ML-WAITING', 'ML-UNREADABLE'], 1], [$report->leftOut, $report->ordersUnnamed()]);

        $item = self::getContainer()->get(ListExternalItemsHandler::class)('website')[0];
        self::getContainer()->get(LinkExternalItemHandler::class)('website', $item->id, [new RequestedLine($this->sticker, null, 1)]);

        self::assertSame(['ML-UNREADABLE'], $this->import()->leftOut);
    }

    public function testAProductRenumberedAndRenamedAfterTheSaleIsStillMatchedByItsId(): void
    {
        $update = self::getContainer()->get(UpdateProductHandler::class);
        $update(new UpdateProduct($this->sticker, 'Lichen', 400, [], reference: 'NEW-STICKER'));
        $update(new UpdateProduct($this->print, 'Clairière', 1_800, ['A4', 'A3'], reference: 'NEW-PRINT'));
        $this->sell(
            ExternalSales::listing('WEB-STICKER', 'Mousse', 400, sku: 'WEB-STICKER', productId: $this->sticker),
            ExternalSales::listing('WEB-PRINT-A3', 'Forêt', 1_800, variation: 'A3', sku: 'WEB-PRINT-A3', productId: $this->print),
        );

        $report = $this->import();

        self::assertSame([1, 0, 0], [$report->ordersImported, $report->ordersWaitingForItems, $report->productsCreated]);
        self::assertSame([[null, -1]], $this->stockOf($this->sticker));
        self::assertSame([['A3', -1]], $this->stockOf($this->print));
    }

    public function testAVariantMissingFromTheProductNamedByIdWaitsAndCreatesNothing(): void
    {
        self::getContainer()->get(RemoveConnectionHandler::class)('website');
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'website', ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef'], unknownItems: UnknownItems::CreateProduct);
        $products = \count(self::getContainer()->get(ListProductsHandler::class)());
        $this->sell(ExternalSales::listing('WEB-GONE-A2', 'Ancien nom', 1_800, variation: 'A2', sku: 'WEB-GONE-A2', productId: $this->print));

        $report = $this->import();

        self::assertSame([0, 1, 1, 0], [$report->ordersImported, $report->ordersWaitingForItems, $report->itemsToLink, $report->productsCreated]);
        self::assertCount($products, self::getContainer()->get(ListProductsHandler::class)());
    }

    #[DataProvider('idsThatNameNoProductOfTheWorkspace')]
    public function testAnIdThatNamesNoProductOfTheWorkspaceLeavesTheSkuToMatch(?string $productId): void
    {
        if ('other' === $productId) {
            self::actAsMemberOf('Voisin');
            $productId = self::createProduct('Voisine', 400);
            self::actAsMemberOf();
        }
        $this->sell(ExternalSales::listing('WEB-STICKER', 'Ancien nom', 400, sku: 'WEB-STICKER', productId: $productId));

        $this->import();

        self::assertSame([$this->sticker], array_column($this->order('ML-0000-0001')->lines, 'productId'));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function idsThatNameNoProductOfTheWorkspace(): iterable
    {
        yield 'no id' => [null];
        yield 'an unknown id' => ['01ARZ3NDEKTSV4RRFFQ69G5FAV'];
        yield 'not an id' => ['nope'];
        yield 'the product of another workspace' => ['other'];
    }

    public function testALinkMadeByTheStudioWinsOverTheId(): void
    {
        $this->sell(ExternalSales::listing('WEB-OLD', 'Ancien nom', 1_800, sku: 'WEB-OLD'));
        $this->import();
        $item = self::getContainer()->get(ListExternalItemsHandler::class)('website')[0];
        self::getContainer()->get(LinkExternalItemHandler::class)('website', $item->id, [new RequestedLine($this->print, 'A3', 1)]);
        $this->sell(ExternalSales::listing('WEB-OLD', 'Ancien nom', 1_800, sku: 'WEB-OLD', productId: $this->sticker));

        $this->import();

        self::assertSame([$this->print], array_column($this->order('ML-0000-0001')->lines, 'productId'));
    }

    private function sell(ExternalLine ...$lines): void
    {
        self::getContainer()->get(FakeWebsiteGateway::class)->willReturn([
            ExternalSales::website('ML-0000-0001', new \DateTimeImmutable('2030-02-06T10:00:00+01:00'), array_values($lines)),
        ]);
    }

    private function import(): ImportReport
    {
        return self::getContainer()->get(ImportSalesHandler::class)('website');
    }

    /**
     * @return list<OrderSummaryView>
     */
    private function imported(): array
    {
        self::getContainer()->get('doctrine')->getManager()->clear();

        return array_values(array_filter(self::getContainer()->get(ListOrdersHandler::class)(), static fn (OrderSummaryView $order): bool => 'website' === $order->source));
    }

    private function summary(string $reference): OrderSummaryView
    {
        return array_values(array_filter($this->imported(), static fn (OrderSummaryView $order): bool => [$reference] === $order->externalReferences))[0];
    }

    private function order(string $reference): OrderView
    {
        return self::getContainer()->get(GetOrderHandler::class)($this->summary($reference)->id);
    }

    /**
     * @return list<array{?string, int}>
     */
    private function stockOf(string $productId): array
    {
        return array_values(array_map(
            static fn ($stock): array => [$stock->variant, $stock->onHand],
            array_filter(self::getContainer()->get(GetProductStockHandler::class)($productId), static fn ($stock): bool => 0 !== $stock->onHand),
        ));
    }
}
