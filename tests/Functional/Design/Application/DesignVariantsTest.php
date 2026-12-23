<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\AddDesignVariant\AddDesignVariantHandler;
use App\Design\Application\ArchiveDesignVariant\ArchiveDesignVariantHandler;
use App\Design\Application\AttachProductToDesign\AttachProductToDesignHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\CreateFormat\CreateFormat;
use App\Design\Application\CreateFormat\CreateFormatHandler;
use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Design\Application\DesignView;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\RenameDesignVariant\RenameDesignVariantHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\BatchUpdateProducts\BatchUpdateProducts;
use App\Product\Application\BatchUpdateProducts\BatchUpdateProductsHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Product\Domain\Exception\VariantNotInDesign;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\DomainExceptions;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DesignVariantsTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $print;
    private string $printCategory;
    private string $square;
    private string $sticker;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $categories = self::getContainer()->get(CreateCategoryHandler::class);
        $createFormat = self::getContainer()->get(CreateFormatHandler::class);
        $this->printCategory = (string) $categories('Print')->id();
        $stickerCategory = (string) $categories('Sticker')->id();
        $this->print = (string) $createFormat(new CreateFormat('Tirage A3', $this->printCategory, 1_500))->id();
        $this->square = (string) $createFormat(new CreateFormat('Tirage 15×15', $this->printCategory, 1_200))->id();
        $this->sticker = (string) $createFormat(new CreateFormat('Sticker brillant', $stickerCategory, 400))->id();
    }

    public function testEachFormatMakesAProductWithTheVariantsOfTheDesign(): void
    {
        $design = $this->validated('Renard', ['Vert', 'Rouge'], [$this->print, $this->sticker]);

        self::assertSame(['Print Renard' => ['Vert', 'Rouge'], 'Sticker Renard' => ['Vert', 'Rouge']], $this->variants());
        self::assertSame(['Vert', 'Rouge'], $this->view($design)->variants);
        self::assertSame(['Vert', 'Rouge'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'designVariants', 'displayName')['Sticker Renard']);

        $this->validated('Loutre', [], [$this->print, $this->square]);
        $variants = $this->variants();
        self::assertSame([[], []], [$variants['Print Loutre Tirage A3'], $variants['Print Loutre Tirage 15×15']]);
    }

    public function testAnAddedVariantIsOfferedOnEveryProductAndCanBeUnticked(): void
    {
        $design = $this->validated('Renard', ['Vert'], [$this->print, $this->sticker]);

        self::getContainer()->get(AddDesignVariantHandler::class)($design, ' Bleu ');
        $this->clear();

        self::assertSame(['Print Renard' => ['Vert', 'Bleu'], 'Sticker Renard' => ['Vert', 'Bleu']], $this->variants());
        self::assertSame(0, $this->product('Print Renard')->onHand);

        $this->tick('Sticker Renard', ['Vert']);
        self::assertSame(['Vert'], $this->variants()['Sticker Renard']);
        $this->tick('Sticker Renard', ['Vert', 'bleu']);
        self::assertSame(['Vert', 'Bleu'], $this->variants()['Sticker Renard']);
    }

    public function testARenamedVariantIsRenamedOnTheProductsAndTheirPastOrders(): void
    {
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $design = $this->validated('Renard', ['Vert', 'Rouge'], [$this->print, $this->sticker]);
        $print = $this->product('Print Renard')->id;
        self::getContainer()->get(RestockHandler::class)(new Restock($print, 'Vert', 3, 900));
        $order = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($print, 'Vert', 1)]))->id();
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Verts', 1_000, DiscountRules::category($this->printCategory, 1, 'Vert')));

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, 'vert', ' Sapin ');
        $this->clear();

        self::assertSame(['Sapin', 'Rouge'], $this->view($design)->variants);
        self::assertSame(['Print Renard' => ['Sapin', 'Rouge'], 'Sticker Renard' => ['Sapin', 'Rouge']], $this->variants());
        self::assertSame(2, $this->product('Print Renard')->onHand);
        self::assertSame(['Print Renard — Sapin'], array_column(self::getContainer()->get(GetOrderHandler::class)($order)->lines, 'label'));
        self::assertSame(['Sapin', 'Rouge'], $this->categoryVariants('Print'));
        self::assertSame(['Print · Sapin'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
    }

    public function testARenameKeepsTheCategoryVariantAnotherProductStillHas(): void
    {
        $design = $this->validated('Renard', ['Vert'], [$this->print]);
        self::createProduct('Loutre', 1_500, 0, ['Vert'], $this->printCategory);

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, 'Vert', 'Sapin');
        $this->clear();

        self::assertSame(['Print Loutre' => ['Vert'], 'Print Renard' => ['Sapin']], $this->variants());
        self::assertSame(['Vert', 'Sapin'], $this->categoryVariants('Print'));
    }

    public function testARenameOntoAVariantTheCategoryAlreadyHasDropsTheOldOne(): void
    {
        $design = $this->validated('Renard', ['Vert'], [$this->print]);
        self::createProduct('Loutre', 1_500, 0, ['Sapin'], $this->printCategory);

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, 'Vert', 'sapin');
        $this->clear();

        self::assertSame(['Sapin'], $this->categoryVariants('Print'));
        self::assertSame(['sapin'], $this->variants()['Print Renard']);
    }

    public function testAnArchivedVariantIsNoLongerOfferedUntilRestored(): void
    {
        $design = $this->validated('Renard', ['Vert', 'Rouge'], [$this->print]);
        $archive = self::getContainer()->get(ArchiveDesignVariantHandler::class);

        $archive($design, 'rouge', true);
        $this->clear();

        self::assertSame(['Rouge'], $this->view($design)->archivedVariants);
        $product = $this->product('Print Renard');
        self::assertSame([['Vert', 'Rouge'], ['Vert'], ['Vert']], [$product->variants, $product->activeVariants, $product->designVariants]);

        $archive($design, 'Rouge', false);
        $this->clear();

        self::assertSame(['Vert', 'Rouge'], $this->product('Print Renard')->activeVariants);
        self::assertSame([], $this->view($design)->archivedVariants);
    }

    public function testAProductWithoutADesignGivesItsVariantsToTheDesignItJoins(): void
    {
        $design = $this->validated('Renard', ['Vert'], [$this->print]);
        $loose = self::createProduct('Renard', 400, 0, ['vert', 'Ocre'], null);

        self::getContainer()->get(AttachProductToDesignHandler::class)($loose, $design, $this->sticker);
        $this->clear();

        self::assertSame(['Vert', 'Ocre'], $this->view($design)->variants);
        self::assertSame(['Vert', 'Ocre'], $this->variants()['Print Renard']);
    }

    public function testADesignedProductOnlyTicksVariantsOfItsDesign(): void
    {
        $this->validated('Renard', ['Vert'], [$this->print]);
        $renard = $this->product('Print Renard')->id;
        $loose = self::createProduct('Loutre', 1_500, 0, ['Or'], $this->printCategory);
        $refusals = [
            fn () => $this->tick('Print Renard', ['Vert', 'Or']),
            static fn () => self::getContainer()->get(BatchUpdateProductsHandler::class)(new BatchUpdateProducts([$renard], addVariants: ['Or'])),
            static fn () => self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($loose, 'Or', $renard, null, 'Or')),
        ];

        foreach ($refusals as $refusal) {
            DomainExceptions::assertThrown(new VariantNotInDesign('Or', 'Renard'), $refusal);
            $this->clear();
        }
    }

    public function testRenamingACategoryVariantRenamesItOnTheDesignAndAllItsProducts(): void
    {
        $design = $this->validated('Renard', ['Vert'], [$this->print, $this->sticker]);

        self::getContainer()->get(RenameCategoryVariantHandler::class)($this->printCategory, 'Vert', 'Sapin');
        $this->clear();

        self::assertSame(['Sapin'], $this->view($design)->variants);
        self::assertSame(['Print Renard' => ['Sapin'], 'Sticker Renard' => ['Sapin']], $this->variants());
        self::assertSame(['Sapin'], $this->categoryVariants('Sticker'));
    }

    public function testADesignWithAProductDerivedFromAnotherTakesItsVariants(): void
    {
        $productId = self::createProduct('Héron', 400, 60, ['5 cm'], null);

        $designId = (string) self::getContainer()->get(DesignProductHandler::class)($productId, $this->sticker);
        $this->clear();

        self::assertSame(['5 cm'], $this->view($designId)->variants);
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
