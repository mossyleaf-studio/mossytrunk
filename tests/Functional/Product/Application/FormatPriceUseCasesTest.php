<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Product\Application\BatchUpdateProducts\BatchUpdateProducts;
use App\Product\Application\BatchUpdateProducts\BatchUpdateProductsHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Product\Application\PriceCategory\PriceCategoryHandler;
use App\Product\Application\RecordSellingPrice\RecordSellingPriceHandler;
use App\Product\Application\SetChannelPrice\SetChannelPriceHandler;
use App\Product\Application\UpdateCategory\UpdateCategoryHandler;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\ExternalSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FormatPriceUseCasesTest extends KernelTestCase
{
    use ActsAsUser;

    private string $category;
    private string $print;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $category = self::getContainer()->get(CreateCategoryHandler::class)('Print', variants: ['15x15', '8x8', 'A3']);
        $this->category = (string) $category->id();
        self::getContainer()->get(PriceCategoryHandler::class)($this->category, ['15x15' => 500, '8x8' => 300, 'A3' => 900]);
        $this->print = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Forêt', null, ['15x15 · vert', '8x8 · vert'], $this->category, reference: 'WEB-PRINT'));
    }

    public function testANewProductTakesTheUsualPricesOfItsFormats(): void
    {
        self::assertSame(['15x15' => 500, '8x8' => 300], $this->pricesOf('Print Forêt'));
    }

    public function testAnImportSellsEachFormatAtItsPriceAndPricesANewFormatFromTheSale(): void
    {
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([ExternalSales::sumUp('TX-1', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_900), [
            ExternalSales::line('Print Forêt', Money::cents(500), variant: '15x15 · vert'),
            ExternalSales::line('Print Forêt', Money::cents(300), variant: '8x8 · vert'),
            ExternalSales::line('Print Forêt', Money::cents(1_100), variant: 'A3'),
        ])]);

        self::getContainer()->get(ImportSalesHandler::class)('sumup');

        $order = self::getContainer()->get(GetOrderHandler::class)(self::getContainer()->get(ListOrdersHandler::class)()[0]->id);
        self::assertSame([500, 300, 1_100], array_column($order->lines, 'unitPrice'));
        self::assertSame(1_100, $this->pricesOf('Print Forêt')['A3'] ?? null);
    }

    public function testAPastPriceAndAChannelPriceAreSetOnOneFormat(): void
    {
        $channel = (string) self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, null);

        self::getContainer()->get(RecordSellingPriceHandler::class)($this->print, 450, new \DateTimeImmutable('-3 days')->format('Y-m-d'), '15x15');
        self::getContainer()->get(SetChannelPriceHandler::class)($this->print, $channel, 350, '8x8');

        $view = $this->view('Print Forêt');
        self::assertContains(['format' => '15x15', 'price' => 450, 'sinceDay' => new \DateTimeImmutable('-3 days')->format('Y-m-d')], $view->priceHistory);
        self::assertSame([[], [$channel => 350]], array_column($view->formats, 'channelPrices'));
    }

    public function testABatchRepricesOneFormatOrTheProductsWithoutFormats(): void
    {
        $zine = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Zine', 700, [], (string) self::getContainer()->get(CreateCategoryHandler::class)('Zine')->id()));
        $batch = self::getContainer()->get(BatchUpdateProductsHandler::class);

        $batch(new BatchUpdateProducts([$this->print, $zine], sellingPriceCents: 800));
        self::assertSame(['15x15' => 500, '8x8' => 300], $this->pricesOf('Print Forêt'));
        self::assertSame(800, $this->view('Zine Zine')->sellingPrice);

        $batch(new BatchUpdateProducts([$this->print, $zine], sellingPriceCents: 650, priceFormat: '15x15'));
        self::assertSame(['15x15' => 650, '8x8' => 300], $this->pricesOf('Print Forêt'));
        self::assertSame(800, $this->view('Zine Zine')->sellingPrice);
    }

    public function testABatchPricesAProductBeforeGivingItItsFirstFormat(): void
    {
        $zine = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Mousse', 700, [], (string) self::getContainer()->get(CreateCategoryHandler::class)('Zine')->id()));

        self::getContainer()->get(BatchUpdateProductsHandler::class)(new BatchUpdateProducts([$zine], sellingPriceCents: 900, changeCategory: true, categoryId: $this->category, addVariants: ['A3']));

        self::assertSame(['A3' => 900], $this->pricesOf('Print Mousse'));
    }

    public function testAVariantMovedToANewProductKeepsItsPricesAndChannelPrices(): void
    {
        $channel = (string) self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, null);
        self::getContainer()->get(SetChannelPriceHandler::class)($this->print, $channel, 350, '8x8');

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->print, '8x8 · vert', null, 'Petite', '8x8 · vert'));

        $moved = $this->view('Print Petite');
        self::assertSame([['name' => '8x8', 'price' => 300, 'channelPrices' => [$channel => 350]]], $moved->formats);
        self::assertSame(['15x15' => 500], $this->pricesOf('Print Forêt'));
    }

    public function testARenamedFormatKeepsItsPrice(): void
    {
        self::getContainer()->get(RenameCategoryVariantHandler::class)($this->category, '15x15', '9x9');

        self::assertSame(['9x9' => 500, '8x8' => 300], $this->pricesOf('Print Forêt'));
    }

    public function testFormatsNamedByNumbersKeepTheirOwnPrices(): void
    {
        $category = self::getContainer()->get(CreateCategoryHandler::class)('Chaussettes', variants: ['38', '40']);
        self::getContainer()->get(PriceCategoryHandler::class)((string) $category->id(), self::bySize(450, 650));

        self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Usuelles', null, ['38', '40'], (string) $category->id()));
        self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Saisies', null, ['38', '40'], (string) $category->id(), formatPrices: self::bySize(500, 700)));

        self::assertSame(self::bySize(450, 650), $this->pricesOf('Chaussettes Usuelles'));
        self::assertSame(self::bySize(500, 700), $this->pricesOf('Chaussettes Saisies'));
    }

    public function testAVariantBecomingAFormatOfItsCategoryKeepsItsPricesAndChannelPrices(): void
    {
        $channel = (string) self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, null);
        $category = (string) self::getContainer()->get(CreateCategoryHandler::class)('Tee')->id();
        $tee = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Forêt', 2_000, ['S', 'M'], $category));
        self::getContainer()->get(SetChannelPriceHandler::class)($tee, $channel, 2_500, '');

        self::getContainer()->get(UpdateCategoryHandler::class)($category, 'Tee', '#5b7f3a', variants: ['S', 'M']);
        self::getContainer()->get(RecordSellingPriceHandler::class)($tee, 1_500, '2020-01-01', 'S');

        self::assertSame([
            ['name' => 'S', 'price' => 2_000, 'channelPrices' => [$channel => 2_500]],
            ['name' => 'M', 'price' => 2_000, 'channelPrices' => [$channel => 2_500]],
        ], $this->view('Tee Forêt')->formats);
    }

    public function testAFormatRenamedLikeAVariantGivesThatVariantThePricesOfItsProduct(): void
    {
        $channel = (string) self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, null);
        $category = (string) self::getContainer()->get(CreateCategoryHandler::class)('Tee')->id();
        $tee = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Forêt', 2_000, ['S'], $category));
        self::getContainer()->get(SetChannelPriceHandler::class)($tee, $channel, 2_500, '');
        self::getContainer()->get(UpdateCategoryHandler::class)($category, 'Tee', '#5b7f3a', variants: ['XL']);

        self::getContainer()->get(RenameCategoryVariantHandler::class)($category, 'XL', 'S');

        self::assertSame([['name' => 'S', 'price' => 2_000, 'channelPrices' => [$channel => 2_500]]], $this->view('Tee Forêt')->formats);
    }

    public function testAnImportKeepsALabelThatIsNoFormatAtTheSalesPrice(): void
    {
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([ExternalSales::sumUp('TX-2', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_300), [
            ExternalSales::line('Lune', Money::cents(500), variant: '15x15', category: 'Print'),
            ExternalSales::line('Lune', Money::cents(800), variant: 'A9 · vert', category: 'Print'),
        ])]);

        self::getContainer()->get(ImportSalesHandler::class)('sumup');

        $order = self::getContainer()->get(GetOrderHandler::class)(self::getContainer()->get(ListOrdersHandler::class)()[0]->id);
        self::assertSame([500, 800], array_column($order->lines, 'unitPrice'));
        self::assertSame(['15x15' => 500], $this->pricesOf('Print Lune'));
    }

    /**
     * @return array<string, int>
     */
    private static function bySize(int $small, int $large): array
    {
        return array_combine(self::sizes(), [$small, $large]);
    }

    /**
     * @return list<string>
     */
    private static function sizes(): array
    {
        return ['38', '40'];
    }

    private function view(string $displayName): ProductView
    {
        $views = array_values(array_filter(self::getContainer()->get(ListProductsHandler::class)(), static fn (ProductView $view): bool => $view->displayName === $displayName));
        self::assertCount(1, $views);

        return $views[0];
    }

    /**
     * @return array<string, int>
     */
    private function pricesOf(string $displayName): array
    {
        return array_column($this->view($displayName)->formats, 'price', 'name');
    }
}
