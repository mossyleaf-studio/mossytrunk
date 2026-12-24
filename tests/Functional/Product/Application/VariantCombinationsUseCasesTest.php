<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\CatalogueIndex;
use App\Integration\Application\StockedCatalogue;
use App\Integration\Application\StockedItem;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\BatchUpdateProducts\BatchUpdateProducts;
use App\Product\Application\BatchUpdateProducts\BatchUpdateProductsHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Product\Domain\ProductRepository;
use App\Stock\Application\GetProductStock\GetProductStockHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class VariantCombinationsUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $print;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $this->print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print', variants: ['15x15', '8x8'])->id();
    }

    public function testAFirstVariantTakesOverWhatTheFormatsHeldAndSold(): void
    {
        $forest = self::createProduct('Forêt', 1_500, 300, ['15x15', '8x8'], $this->print);
        self::getContainer()->get(RestockHandler::class)(new Restock($forest, '15x15', 5, 1_500));
        $order = $this->order($forest, '15x15');
        $this->clear();

        $this->update($forest, ['15x15 · vert', '15x15 · rouge', '8x8 · vert']);

        self::assertSame(['15x15 · vert' => 4], array_filter($this->stock($forest)));
        self::assertSame(['Print Forêt — 15x15 · vert'], array_column(self::getContainer()->get(GetOrderHandler::class)($order)->lines, 'label'));
        self::assertSame(['15x15', '8x8'], array_column(self::getContainer()->get(ListCategoriesHandler::class)(), 'variants', 'name')['Print'], 'a typed variant is not added to the category');
    }

    public function testAVariantRetypedInAnotherCaseKeepsItsStockAsOneItem(): void
    {
        $forest = self::createProduct('Forêt', 1_500, 300, ['15x15 · vert'], $this->print);
        self::getContainer()->get(RestockHandler::class)(new Restock($forest, '15x15 · vert', 5, 1_500));
        $order = $this->order($forest, '15x15 · vert');
        $this->clear();

        $this->update($forest, ['15x15 · Vert']);
        $this->order($forest, '15x15 · Vert');
        $this->clear();

        self::assertSame(['15x15 · Vert' => 3], array_filter($this->stock($forest)));
        self::assertSame(['Print Forêt — 15x15 · Vert'], array_column(self::getContainer()->get(GetOrderHandler::class)($order)->lines, 'label'));
    }

    public function testAVariantSwappedForItsOtherCaseInABatchEditKeepsItsStockAsOneItem(): void
    {
        $forest = self::createProduct('Forêt', 1_500, 300, ['15x15 · vert'], $this->print);
        self::getContainer()->get(RestockHandler::class)(new Restock($forest, '15x15 · vert', 5, 1_500));
        $this->clear();

        self::getContainer()->get(BatchUpdateProductsHandler::class)(new BatchUpdateProducts([$forest], addVariants: ['Vert'], removeVariants: ['vert']));

        self::assertSame(
            [['variant' => '15x15 · Vert', 'on_hand' => 5]],
            self::getContainer()->get(Connection::class)->fetchAllAssociative('SELECT variant, on_hand FROM stock_item'),
        );
    }

    public function testAProductWithoutVariantMovesToItsFirstOne(): void
    {
        $stickers = (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker')->id();
        $fox = self::createProduct('Renard', 400, categoryId: $stickers);
        self::getContainer()->get(RestockHandler::class)(new Restock($fox, null, 3, 100));
        $order = $this->order($fox, null);
        $this->clear();

        self::getContainer()->get(BatchUpdateProductsHandler::class)(new BatchUpdateProducts([$fox], addVariants: ['vert', 'rouge']));
        $this->clear();

        self::assertSame(['vert' => 2], array_filter($this->stock($fox)));
        self::assertSame(['Sticker Renard — vert'], array_column(self::getContainer()->get(GetOrderHandler::class)($order)->lines, 'label'));
    }

    public function testRenamingAFormatRenamesTheCombinationsAndTheirDiscounts(): void
    {
        $forest = self::createProduct('Forêt', 1_500, 300, ['15x15 · vert', '8x8 · vert'], $this->print);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice(
            'Carrés',
            2_000,
            DiscountRules::category($this->print, 1, '15x15'),
            DiscountRules::product($forest, 1, '8x8 · vert'),
        ));
        self::getContainer()->get(RestockHandler::class)(new Restock($forest, '15x15 · vert', 5, 1_500));
        $order = $this->order($forest, '15x15 · vert');
        $this->clear();

        self::getContainer()->get(RenameCategoryVariantHandler::class)($this->print, '15x15', 'Carré');
        $this->clear();

        self::assertSame(['Carré · vert', '8x8 · vert'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'variants', 'name')['Forêt']);
        self::assertSame(['Carré · vert' => 4], array_filter($this->stock($forest)));
        self::assertSame(['Print Forêt — Carré · vert'], array_column(self::getContainer()->get(GetOrderHandler::class)($order)->lines, 'label'));
        self::assertSame(['Print · Carré', 'Print Forêt · 8x8 · vert'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
    }

    public function testACombinationIsPublishedWithItsPartsAndFoundByItsSku(): void
    {
        self::createProduct('Forêt', 1_500, 300, ['15x15 · vert', '8x8'], $this->print, reference: 'P-FOR');
        $this->clear();

        $items = self::getContainer()->get(StockedCatalogue::class)->pricedOn(null)[0]->items;

        self::assertSame([['15x15 · vert', '15x15', 'vert'], ['8x8', '8x8', null]], array_map(static fn (StockedItem $item): array => [$item->variant, $item->format, $item->option], $items));
        self::assertSame('15x15 · vert', (new CatalogueIndex(self::getContainer()->get(ProductRepository::class)))->withVariantSku($items[0]->sku)[1] ?? null);
    }

    private function order(string $product, ?string $variant): string
    {
        return (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($product, $variant, 1)]))->id();
    }

    /**
     * @param list<string> $variants
     */
    private function update(string $product, array $variants): void
    {
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($product, 'Forêt', 1_500, $variants, $this->print));
        $this->clear();
    }

    /**
     * @return array<string, int>
     */
    private function stock(string $product): array
    {
        $stock = [];
        foreach (self::getContainer()->get(GetProductStockHandler::class)($product) as $item) {
            $stock[(string) $item->variant] = $item->onHand;
        }

        return $stock;
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
