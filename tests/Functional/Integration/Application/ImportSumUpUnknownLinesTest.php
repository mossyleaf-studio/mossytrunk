<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\IdentifyOrderLine\IdentifyOrderLine;
use App\Order\Application\IdentifyOrderLine\IdentifyOrderLineHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\RequestedLine;
use App\Order\Application\SplitOrderLine\SplitOrderLine;
use App\Order\Application\SplitOrderLine\SplitOrderLineHandler;
use App\Order\Domain\Exception\LineAlreadyIdentified;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Shared\Domain\Money;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\ImportsSumUpSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportSumUpUnknownLinesTest extends KernelTestCase
{
    use ImportsSumUpSales;

    public function testLinesWithoutNameAreImportedAsUnknownProductsAtTheirOwnPrice(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-FREE1', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(700), [ExternalSales::line('', Money::cents(700), 1)]),
            ExternalSales::sumUp('TX-FREE2', new \DateTimeImmutable('2030-03-14T13:00:00Z'), Money::cents(1_200), [ExternalSales::line(' ', Money::cents(1_000), 1, 'Print'), ExternalSales::line('', Money::cents(200), 1)]),
        ]);

        $report = $this->import();

        self::assertSame(2, $report->ordersImported);
        self::assertSame(0, $report->productsCreated);
        self::assertSame([], self::getContainer()->get(ListProductsHandler::class)());
        $orders = self::ordersBySale();
        self::assertSame([700, 1_200], [$orders['TX-FREE1']->total, $orders['TX-FREE2']->total]);
        $lines = self::getContainer()->get(GetOrderHandler::class)($orders['TX-FREE2']->id)->lines;
        self::assertEqualsCanonicalizing([[null, 'Unknown product', 1_000], [null, 'Unknown product', 200]], array_map(static fn (array $line): array => [$line['productId'], $line['label'], $line['unitPrice']], $lines));
    }

    public function testHiddenCharactersOfAVariantNameBecomeSpaces(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-ODD', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_600), [
                ExternalSales::line('Print', Money::cents(700), 1, variant: "Bleu\0nuit\t"),
                ExternalSales::line('Pin', Money::cents(900), 1, variant: "\x7F"),
            ]),
        ]);

        self::assertSame(1, $this->import()->ordersImported);
        $variants = array_column(array_map(static fn ($product): array => ['name' => $product->displayName, 'variants' => $product->variants], self::getContainer()->get(ListProductsHandler::class)()), 'variants', 'name');
        self::assertSame(['Bleu nuit'], $variants['Print']);
        self::assertSame([], $variants['Pin']);
    }

    public function testAnUnknownProductLineIsLinkedLaterAndTakesStock(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $print = self::createProduct('Print', 1_500, 0, ['A4', 'A3']);
        self::getContainer()->get(RestockHandler::class)(new Restock($print, 'A3', 5, 2_000));
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-FREE', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(2_400), [ExternalSales::line('', Money::cents(1_200), 2)]),
        ]);
        $this->import();
        $orderId = self::getContainer()->get(ListOrdersHandler::class)()[0]->id;
        $lineId = self::getContainer()->get(GetOrderHandler::class)($orderId)->lines[0]['id'];

        self::getContainer()->get(IdentifyOrderLineHandler::class)(new IdentifyOrderLine($orderId, $lineId, $print, 'a3'));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $order = self::getContainer()->get(GetOrderHandler::class)($orderId);
        self::assertSame([$print, 'Print — A3', 1_200, 800], [$order->lines[0]['productId'], $order->lines[0]['label'], $order->lines[0]['unitPrice'], $order->lines[0]['cost']]);
        self::assertSame(2_400, $order->total);
        $stock = array_column(self::getContainer()->get(ListProductsHandler::class)()[0]->stock, 'onHand', 'variant');
        self::assertSame(3, $stock['A3']);

        $this->expectException(LineAlreadyIdentified::class);
        self::getContainer()->get(IdentifyOrderLineHandler::class)(new IdentifyOrderLine($orderId, $lineId, $print, 'A4'));
    }

    public function testAnAmountTypedForSeveralItemsIsSplitIntoTheirProductsWithTheDiscountThatExplainsThePrice(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $print = self::createProduct('Print', 600);
        $keychain = self::createProduct('Keychain', 1_200);
        self::getContainer()->get(RestockHandler::class)(new Restock($keychain, null, 5, 300));
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Print et porte-clés pour 15 €', 1_500, DiscountRules::product($print, 1), DiscountRules::product($keychain, 1)));
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-FREE', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(2_500), [ExternalSales::line('', Money::cents(1_500), 1), ExternalSales::line('', Money::cents(1_000), 1)]),
        ]);
        $this->import();
        $orderId = self::getContainer()->get(ListOrdersHandler::class)()[0]->id;
        $lines = self::getContainer()->get(GetOrderHandler::class)($orderId)->lines;

        $split = self::getContainer()->get(SplitOrderLineHandler::class);
        $split(new SplitOrderLine($orderId, $lines[0]['id'], [new RequestedLine($print, null, 1), new RequestedLine($keychain, null, 1)]));
        $split(new SplitOrderLine($orderId, $lines[1]['id'], [new RequestedLine($keychain, null, 1)]));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $order = self::getContainer()->get(GetOrderHandler::class)($orderId);
        self::assertSame([['Print', 1, 600], ['Keychain', 2, 1_200]], array_map(static fn (array $line): array => [$line['label'], $line['quantity'], $line['unitPrice']], $order->lines));
        self::assertSame([['Print et porte-clés pour 15 €', 300], ['SumUp discount', 200]], array_map(static fn (array $discount): array => [$discount['label'], $discount['amount']], $order->discounts));
        self::assertSame(2_500, $order->total);
        self::assertSame(3, array_column(self::getContainer()->get(ListProductsHandler::class)(), 'stock', 'name')['Keychain'][0]['onHand']);
    }

    public function testAmountsTypedForOneBasketAreSplitTogetherIntoTheirProducts(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $sticker = self::createProduct('Sticker', 300);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-SPLIT', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(800), [ExternalSales::line('', Money::cents(400), 1), ExternalSales::line('', Money::cents(400), 1)]),
        ]);
        $this->import();
        $orderId = self::getContainer()->get(ListOrdersHandler::class)()[0]->id;
        $lines = self::getContainer()->get(GetOrderHandler::class)($orderId)->lines;

        self::getContainer()->get(SplitOrderLineHandler::class)(new SplitOrderLine($orderId, $lines[0]['id'], [new RequestedLine($sticker, null, 3)], [$lines[1]['id']]));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $order = self::getContainer()->get(GetOrderHandler::class)($orderId);
        self::assertSame([['Sticker', 3, 300]], array_map(static fn (array $line): array => [$line['label'], $line['quantity'], $line['unitPrice']], $order->lines));
        self::assertSame([['SumUp discount', 100]], array_map(static fn (array $discount): array => [$discount['label'], $discount['amount']], $order->discounts));
        self::assertSame(800, $order->total);
    }
}
