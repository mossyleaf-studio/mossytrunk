<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\AddDesignVariant\AddDesignVariantHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\CreateFormat\CreateFormat;
use App\Design\Application\CreateFormat\CreateFormatHandler;
use App\Design\Application\RenameDesignVariant\RenameDesignVariantHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Product\Application\BatchUpdateProducts\BatchUpdateProducts;
use App\Product\Application\BatchUpdateProducts\BatchUpdateProductsHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Application\UpdateCategory\UpdateCategoryHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CategoryArchivedDesignVariantsTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $print;
    private string $printCategory;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->printCategory = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print')->id();
        $this->print = (string) self::getContainer()->get(CreateFormatHandler::class)(new CreateFormat('Tirage A3', $this->printCategory, 1_500))->id();
    }

    public function testAVariantAddedOrValidatedOnADesignIsNoLongerArchivedInItsCategory(): void
    {
        self::createProduct('Loutre', 1_500, 0, ['Vert', 'Bleu', 'Or'], $this->printCategory);
        $this->archiveInCategory(['Vert', 'Bleu', 'Or']);

        $design = $this->validated('Renard', ['vert'], [$this->print]);
        self::assertSame(['Vert'], $this->product('Print Renard')->activeVariants);

        self::getContainer()->get(AddDesignVariantHandler::class)($design, 'bleu');
        $this->clear();

        self::assertSame(['Vert', 'Bleu'], $this->product('Print Renard')->activeVariants);
        self::assertSame(['Or'], $this->categoryArchived('Print'));
    }

    public function testAVariantARenameGivesAProductIsNoLongerArchivedInItsCategory(): void
    {
        self::createProduct('Loutre', 1_500, 0, ['Or'], $this->printCategory);
        $this->archiveInCategory(['Or']);
        $design = $this->validated('Renard', ['Vert'], [$this->print]);

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, 'Vert', 'or');
        $this->clear();

        self::assertSame(['or'], $this->product('Print Renard')->activeVariants);
    }

    public function testRenamingAnArchivedCategoryVariantADesignDeclaresKeepsItArchived(): void
    {
        $this->validated('Renard', ['Vert', 'Rouge'], [$this->print]);
        $this->archiveInCategory(['Vert']);

        self::getContainer()->get(RenameCategoryVariantHandler::class)($this->printCategory, 'Vert', 'Olive');
        $this->clear();

        self::assertSame(['Olive'], $this->categoryArchived('Print'));
        self::assertSame(['Rouge'], $this->product('Print Renard')->activeVariants);
    }

    public function testAVariantTypedOnAProductIsNoLongerArchivedInItsCategory(): void
    {
        $loutre = self::createProduct('Loutre', 1_500, 0, ['Vert', 'Bleu', 'Or', 'Ocre'], $this->printCategory);
        $this->archiveInCategory(['Vert', 'Bleu', 'Or', 'Ocre']);
        $heron = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Héron', 1_500, ['vert'], $this->printCategory));
        $this->clear();

        self::getContainer()->get(BatchUpdateProductsHandler::class)(new BatchUpdateProducts([$heron], addVariants: ['bleu']));
        $this->clear();
        $this->tick('Print Héron', ['Vert', 'Bleu', 'Or']);
        $this->tick('Print Loutre', ['Vert', 'Bleu', 'Or', 'Ocre']);

        self::assertSame(['Vert', 'Bleu', 'Or'], $this->product('Print Héron')->activeVariants);
        self::assertSame(['Ocre'], $this->categoryArchived('Print'), 'saving a product again brings nothing back');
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

    /**
     * @param list<string> $variants
     */
    private function archiveInCategory(array $variants): void
    {
        self::getContainer()->get(UpdateCategoryHandler::class)($this->printCategory, 'Print', '#2f7f7a', archivedVariants: $variants);
        $this->clear();
    }

    /**
     * @return list<string>
     */
    private function categoryArchived(string $name): array
    {
        return array_column(self::getContainer()->get(ListCategoriesHandler::class)(), 'archivedVariants', 'name')[$name];
    }

    private function product(string $displayName): ProductView
    {
        return array_column(self::getContainer()->get(ListProductsHandler::class)(), null, 'displayName')[$displayName];
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
