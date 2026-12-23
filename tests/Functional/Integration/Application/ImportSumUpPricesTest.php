<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\ListOrders\OrderSummaryView;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\RecordSellingPrice\RecordSellingPriceHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\Money;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\ImportsSumUpSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportSumUpPricesTest extends KernelTestCase
{
    use ImportsSumUpSales;

    public function testImportedOrdersTakeTheirUnitsFromStockInChronologicalOrder(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $badge = (string) self::createProduct('Badge', 300, 50);
        self::getContainer()->get(RestockHandler::class)(new Restock($badge, null, 2, 100));
        self::getContainer()->get(RestockHandler::class)(new Restock($badge, null, 2, 400));
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-LATE', new \DateTimeImmutable('2030-03-14T15:00:00Z'), Money::cents(600), [ExternalSales::line('Badge', Money::cents(300), 2)]),
            ExternalSales::sumUp('TX-EARLY', new \DateTimeImmutable('2030-03-14T10:00:00Z'), Money::cents(600), [ExternalSales::line('Badge', Money::cents(300), 2)]),
        ]);

        $this->import();
        self::getContainer()->get('doctrine')->getManager()->clear();

        $orders = self::getContainer()->get(ListOrdersHandler::class)();
        $costs = [];
        foreach ($orders as $order) {
            $costs[$order->externalReferences[0]] = self::getContainer()->get(GetOrderHandler::class)($order->id)->costOfGoods;
        }
        self::assertSame(['TX-LATE' => 400, 'TX-EARLY' => 100], $costs);
        $product = array_values(array_filter(self::getContainer()->get(ListProductsHandler::class)(), static fn ($view): bool => $view->id === $badge))[0];
        self::assertSame(0, $product->onHand);
    }

    public function testSalesAreListedAtThePriceOfTheChannelLinkedToTheService(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $channel = (string) self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, 'sumup');
        $badge = self::createProduct('Badge', 300, 50);
        self::createProduct('Aimant', 500, 50);
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($badge, 'Badge', 300, [], channelPrices: ['' => [$channel => 250]]));
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-CHANNEL', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(900), [
                ExternalSales::line('Badge', Money::cents(250), 2),
                ExternalSales::line('Aimant', Money::cents(400), 1),
            ]),
        ]);

        $this->import();

        $order = self::getContainer()->get(GetOrderHandler::class)(self::getContainer()->get(ListOrdersHandler::class)()[0]->id);
        self::assertSame([250, 500], array_column($order->lines, 'unitPrice'));
        self::assertSame(100, $order->discountTotal, 'only the magnet was sold below its price');
    }

    public function testSalesAreListedAtThePriceOfTheirDay(): void
    {
        $this->scheduleEvent('Japan Expo', '2026-07-09', '2026-07-12');
        $badge = self::createProduct('Badge', 300, 50);
        self::getContainer()->get(RecordSellingPriceHandler::class)($badge, 250, '2026-07-01');
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-JULY', new \DateTimeImmutable('2026-07-10T12:00:00Z'), Money::cents(250), [ExternalSales::line('Badge', Money::cents(250), 1)]),
        ]);

        $this->import();

        $order = self::getContainer()->get(GetOrderHandler::class)(self::getContainer()->get(ListOrdersHandler::class)()[0]->id);
        self::assertSame([250], array_column($order->lines, 'unitPrice'));
        self::assertSame(0, $order->discountTotal, 'the July price was paid: no discount');
    }

    public function testADiscountRuleMatchingSumUpsDiscountReplacesIt(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print')->id();
        $sticker = (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker')->id();
        self::createProduct('Forêt', 1_200, categoryId: $print);
        self::createProduct('Mousse', 600, categoryId: $sticker);
        $rule = (string) self::getContainer()->get(CreateDiscountRuleHandler::class)(
            DiscountRules::fixedPrice('2 prints et 1 sticker pour 18 €', 1_800, DiscountRules::category($print, 2), DiscountRules::category($sticker, 1)),
        );
        $lines = [ExternalSales::line('Print Forêt', Money::cents(900), 2), ExternalSales::line('Sticker Mousse', Money::cents(450), 1)];
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-RULE', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_800), $lines),
            ExternalSales::sumUp('TX-ROUNDED', new \DateTimeImmutable('2030-03-14T13:00:00Z'), Money::cents(1_801), $lines),
            ExternalSales::sumUp('TX-OTHER', new \DateTimeImmutable('2030-03-14T14:00:00Z'), Money::cents(1_750), $lines),
        ]);

        $this->import();

        $orders = array_map(static fn (OrderSummaryView $order): string => $order->id, self::ordersBySale());
        $discounts = static fn (string $reference): array => self::getContainer()->get(GetOrderHandler::class)($orders[$reference])->discounts;
        self::assertSame([['label' => '2 prints et 1 sticker pour 18 €', 'amount' => 1_200, 'ruleId' => $rule]], $discounts('TX-RULE'));
        self::assertSame([['label' => '2 prints et 1 sticker pour 18 €', 'amount' => 1_200, 'ruleId' => $rule]], $discounts('TX-ROUNDED'));
        self::assertSame(1_800, self::getContainer()->get(GetOrderHandler::class)($orders['TX-ROUNDED'])->total);
        self::assertSame([['label' => 'SumUp discount', 'amount' => 1_250, 'ruleId' => null]], $discounts('TX-OTHER'));
    }

    public function testDiscountedLinesNeitherLowerTheProductPriceNorTheOrderTotal(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::createProduct('Mousse', 283);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-BUNDLE', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(800), [
                ExternalSales::line('Calcifer', Money::cents(267), 1),
                ExternalSales::line('Lichen', Money::cents(267), 1),
                ExternalSales::line('Fougère', Money::cents(266), 1),
            ]),
            ExternalSales::sumUp('TX-SINGLE', new \DateTimeImmutable('2030-03-14T13:00:00Z'), Money::cents(300), [ExternalSales::line('Calcifer', Money::cents(300), 1)]),
            ExternalSales::sumUp('TX-MOUSSE', new \DateTimeImmutable('2030-03-14T14:00:00Z'), Money::cents(300), [ExternalSales::line('Mousse', Money::cents(300), 1)]),
        ]);

        $this->import();

        $prices = array_column(self::getContainer()->get(ListProductsHandler::class)(), 'sellingPrice', 'name');
        self::assertSame(300, $prices['Calcifer'], 'highest price SumUp charged');
        self::assertSame(283, $prices['Mousse'], 'existing products are not modified');
        $orders = self::ordersBySale();
        self::assertSame(300, $orders['TX-SINGLE']->total);
        self::assertSame(300, $orders['TX-MOUSSE']->total, 'charged more than the catalogue price');
        self::assertSame(800, $orders['TX-BUNDLE']->total);
    }
}
