<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Application\ExternalSale;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Shared\Domain\Money;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\ImportsSumUpSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportSumUpProductsTest extends KernelTestCase
{
    use ImportsSumUpSales;

    public function testLinesAreMatchedToExistingProductVariants(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::createProduct('Tote bag', 1_500, 500);
        self::createProduct('Print A4', 2_000, 600, ['Mousse', 'Fougère']);

        $report = $this->import();

        self::assertSame(1, $report->productsCreated, 'only Sticker Mousse is new');
        $orders = self::getContainer()->get(ListOrdersHandler::class)();
        self::assertSame(4, $orders[0]->itemCount, 'Tote bag, Sticker Mousse, Print A4 Fougère and a typed amount');
    }

    public function testProductWithVariantsButNoVariantInSumUpWaitsToBeLinked(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::createProduct('T-shirt', 2_000, 0, ['S', 'M']);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-TS', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(2_000), [ExternalSales::line('T-shirt', Money::cents(2_000), 1)]),
        ]);

        $report = $this->import();

        self::assertSame(0, $report->ordersImported);
        self::assertSame(1, $report->ordersWaitingForItems);
        self::assertSame(1, $report->itemsToLink);
    }

    public function testCategoryBecomesTheProductCategoryAndItsProductsAreMatchedByTheNextImport(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $gateway = self::getContainer()->get(FakeSumUpGateway::class);
        $sale = static fn (string $code, string $at): ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable($at), Money::cents(3_000), [
            ExternalSales::line('Print Forêt', Money::cents(1_500), 1, 'Print'),
            ExternalSales::line('Rivière', Money::cents(1_500), 1, 'print'),
        ]);
        $gateway->willReturn([$sale('TX-1', '2030-03-14T12:00:00Z')]);

        $report = $this->import();

        self::assertSame(1, $report->categoriesCreated);
        $products = self::getContainer()->get(ListProductsHandler::class)();
        self::assertSame(['Print Forêt', 'Print Rivière'], array_column($products, 'displayName'));
        self::assertSame(['Forêt', 'Rivière'], array_column($products, 'name'));
        self::assertSame(['PRI-FOR', 'PRI-RIV'], array_column($products, 'reference'));

        $gateway->willReturn([$sale('TX-1', '2030-03-14T12:00:00Z'), $sale('TX-2', '2030-03-14T13:00:00Z')]);
        $report = $this->import();

        self::assertSame(0, $report->productsCreated);
        self::assertSame(['Print Forêt', 'Print Rivière'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'displayName'));
    }

    public function testDescriptionIsTheVariant(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::createProduct('Zine', 1_000);
        self::createProduct('T-shirt', 2_000, 0, ['S', 'M']);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-VARIANTS', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(10_500), [
                ExternalSales::line('Forêt', Money::cents(1_500), 1, variant: 'A4'),
                ExternalSales::line('Forêt', Money::cents(2_000), 1, variant: 'A3'),
                ExternalSales::line('T-shirt', Money::cents(2_000), 1, variant: 'm'),
                ExternalSales::line('T-shirt', Money::cents(2_000), 1, variant: 'XL'),
                ExternalSales::line('T-shirt S', Money::cents(2_000), 1),
                ExternalSales::line('Zine', Money::cents(1_000), 1, variant: 'Prix normal'),
            ]),
        ]);

        $report = $this->import();

        self::assertSame(1, $report->ordersImported);
        self::assertSame(1, $report->productsCreated);
        $variants = array_column(self::getContainer()->get(ListProductsHandler::class)(), 'variants', 'name');
        self::assertSame(['A4', 'A3'], $variants['Forêt']);
        self::assertSame(['S', 'M', 'XL'], $variants['T-shirt']);
        self::assertSame([], $variants['Zine']);
    }

    public function testProductsSplitPerVariantAreRecognised(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::createProduct('Mug Lichen', 1_200);
        self::createProduct('Mug (Fougère)', 1_200);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-SPLIT', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(2_400), [
                ExternalSales::line('Mug', Money::cents(1_200), 1, variant: 'Lichen'),
                ExternalSales::line('Mug', Money::cents(1_200), 1, variant: 'Fougère'),
            ]),
        ]);

        $report = $this->import();

        self::assertSame(1, $report->ordersImported);
        self::assertSame(0, $report->productsCreated);
        self::assertSame([[], []], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'variants'));
    }

    public function testAProductOfACategoryPrefixingNamesIsMatchedByItsOwnNameAndSoleVariant(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $sticker = (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker', variants: ['mat'])->id();
        self::createProduct('Black kitties Vase Sticker', 300, 0, ['mat'], $sticker);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-BK', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(300), [ExternalSales::line('Black kitties Vase Sticker', Money::cents(300), 1)]),
        ]);

        $report = $this->import();

        self::assertSame([1, 0], [$report->ordersImported, $report->productsCreated]);
        $order = self::getContainer()->get(ListOrdersHandler::class)()[0];
        self::assertSame('Sticker Black kitties Vase Sticker — mat', self::getContainer()->get(GetOrderHandler::class)($order->id)->lines[0]['label']);
    }

    public function testAnOwnNameSharedByProductsOfSeveralCategoriesIsNotGuessed(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $types = self::getContainer()->get(CreateCategoryHandler::class);
        self::createProduct('Mousse', 300, categoryId: (string) $types('Sticker')->id());
        self::createProduct('Mousse', 1_500, categoryId: (string) $types('Print')->id());
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-MO', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(300), [ExternalSales::line('Mousse', Money::cents(300), 1)]),
        ]);

        self::assertSame(1, $this->import()->productsCreated);
    }

    public function testTypedProductsAreMatchedByDisplayName(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $sticker = (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker')->id();
        self::createProduct('Mousse', 400, 60, categoryId: $sticker);

        $report = $this->import();

        self::assertSame(2, $report->productsCreated, '"Sticker Mousse" is the existing typed product');
    }

    public function testProductsWithoutCategoryJoinTheMiscellaneousCategoryCreatedOnce(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::createProduct('Badge', 300);

        $this->import();

        $types = array_map(static fn ($type): array => [$type->name, $type->code, $type->prefixesNames], self::getContainer()->get(ListCategoriesHandler::class)());
        self::assertSame([['Miscellaneous', 'MIS', false], ['Print', 'PRI', true]], $types);
        self::assertSame(['Badge' => 'Miscellaneous', 'Sticker Mousse' => 'Miscellaneous', 'Tote bag' => 'Miscellaneous', 'A4 (Fougère)' => 'Print'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'categoryName', 'name'));
    }
}
