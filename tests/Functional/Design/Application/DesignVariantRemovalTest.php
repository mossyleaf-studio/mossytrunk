<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\CreateFormat\CreateFormat;
use App\Design\Application\CreateFormat\CreateFormatHandler;
use App\Design\Application\DesignView;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\RemoveDesignVariant\RemoveDesignVariantHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\Exception\VariantSoldOrStocked;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\DiscountRules;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DesignVariantRemovalTest extends KernelTestCase
{
    use ActsAsUser;

    private string $print;
    private string $sticker;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $categories = self::getContainer()->get(CreateCategoryHandler::class);
        $createFormat = self::getContainer()->get(CreateFormatHandler::class);
        $this->print = (string) $createFormat(new CreateFormat('Tirage A3', (string) $categories('Print')->id(), 1_500))->id();
        $this->sticker = (string) $createFormat(new CreateFormat('Sticker brillant', (string) $categories('Sticker')->id(), 400))->id();
    }

    public function testAVariantNeverSoldNorStockedIsRemovedFromTheProducts(): void
    {
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $design = $this->validated('Renard', ['Vert', 'Rouge'], [$this->print, $this->sticker]);
        self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($this->product('Print Renard')->id, 'Vert', 1)]));

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, 'rouge');
        $this->clear();

        self::assertSame(['Vert'], $this->view($design)->variants);
        self::assertSame(['Print Renard' => ['Vert'], 'Sticker Renard' => ['Vert']], $this->variants());
        self::assertSame(['Vert'], $this->categoryVariants('Print'));
    }

    public function testAStockedVariantIsNotRemoved(): void
    {
        $design = $this->validated('Renard', ['Vert', 'Rouge'], [$this->print]);
        self::getContainer()->get(RestockHandler::class)(new Restock($this->product('Print Renard')->id, 'Rouge', 3, 900));

        $this->expectExceptionObject(new VariantSoldOrStocked('Rouge'));

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, 'Rouge');
    }

    public function testAVariantOnASupplierOrderIsNotRemoved(): void
    {
        $design = $this->validated('Renard', ['Vert', 'Rouge'], [$this->print]);
        $supplier = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        self::getContainer()->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplier, new \DateTimeImmutable('2030-03-01'), [new PurchaseLine($this->product('Print Renard')->id, 'Rouge', 20, 3_000)]));

        $this->expectExceptionObject(new VariantSoldOrStocked('rouge'));

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, 'rouge');
    }

    public function testAVariantOfADesignWithoutProductsIsRemoved(): void
    {
        $design = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Loutre', null, null, [], ['Vert', 'Rouge']));

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, 'Rouge');
        $this->clear();

        self::assertSame(['Vert'], $this->view($design)->variants);
    }

    public function testASoldVariantIsNotRemovedEvenOnceUnticked(): void
    {
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $design = $this->validated('Renard', ['Vert', 'Rouge'], [$this->print]);
        self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($this->product('Print Renard')->id, 'Rouge', 1)]));
        $this->tick('Print Renard', ['Vert']);

        $this->expectExceptionObject(new VariantSoldOrStocked('Rouge'));

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, 'Rouge');
    }

    public function testAVariantADiscountTargetsOnAProductIsNotRemoved(): void
    {
        $design = $this->validated('Renard', ['Vert', 'Rouge'], [$this->print]);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Rouges', 1_000, DiscountRules::product($this->product('Print Renard')->id, 1, 'Rouge')));

        $this->expectExceptionObject(new VariantInUse('Rouge'));

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, 'Rouge');
    }

    /**
     * @param list<string> $variants
     * @param list<string> $formatIds
     */
    private function validated(string $name, array $variants, array $formatIds): string
    {
        $designId = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign($name, null, null, $formatIds, $variants));
        self::getContainer()->get(ValidateDesignHandler::class)($designId);
        $this->clear();

        return $designId;
    }

    /**
     * @param list<string> $variants
     */
    private function tick(string $displayName, array $variants): void
    {
        $product = $this->product($displayName);
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($product->id, $product->name, $product->sellingPrice, $variants, $product->categoryId));
        $this->clear();
    }

    private function product(string $displayName): ProductView
    {
        return array_column(self::getContainer()->get(ListProductsHandler::class)(), null, 'displayName')[$displayName];
    }

    /**
     * @return array<string, list<string>>
     */
    private function variants(): array
    {
        $variants = array_column(self::getContainer()->get(ListProductsHandler::class)(), 'variants', 'displayName');
        ksort($variants);

        return $variants;
    }

    /**
     * @return list<string>
     */
    private function categoryVariants(string $name): array
    {
        return array_column(self::getContainer()->get(ListCategoriesHandler::class)(), 'variants', 'name')[$name];
    }

    private function view(string $designId): DesignView
    {
        return self::getContainer()->get(GetDesignHandler::class)($designId);
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
