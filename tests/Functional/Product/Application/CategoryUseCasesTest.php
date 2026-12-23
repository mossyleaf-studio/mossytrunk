<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\UpdateCategory\UpdateCategoryHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Domain\Category;
use App\Product\Domain\Exception\CategoryAlreadyExists;
use App\Product\Domain\Exception\CategoryCodeAlreadyUsed;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DomainExceptions;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CategoryUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testCodesAreUnique(): void
    {
        $create = self::getContainer()->get(CreateCategoryHandler::class);
        $create('Print');
        $create('Pringles');

        $categories = self::getContainer()->get(ListCategoriesHandler::class)();

        self::assertSame(['Pringles' => 'PRI2', 'Print' => 'PRI'], array_column($categories, 'code', 'name'));
    }

    public function testCodeIsChosenAtCreationAndChangedLater(): void
    {
        $create = self::getContainer()->get(CreateCategoryHandler::class);
        $print = (string) $create('Print', code: 'aff')->id();
        $create('Sticker');

        self::getContainer()->get(UpdateCategoryHandler::class)($print, 'Print', '#2f7f7a', 'PRT');

        $categories = self::getContainer()->get(ListCategoriesHandler::class)();
        self::assertSame(['Print' => 'PRT', 'Sticker' => 'STI'], array_column($categories, 'code', 'name'));
    }

    public function testChosenCodeIsUnique(): void
    {
        $create = self::getContainer()->get(CreateCategoryHandler::class);
        $create('Print');
        $sticker = (string) $create('Sticker')->id();

        try {
            $create('Affiche', code: 'PRI');
            self::fail('a used code is refused at creation');
        } catch (CategoryCodeAlreadyUsed) {
        }

        $this->expectException(CategoryCodeAlreadyUsed::class);
        self::getContainer()->get(UpdateCategoryHandler::class)($sticker, 'Sticker', '#2f7f7a', 'pri');
    }

    public function testColorIsChosenOrTakenFromThePalette(): void
    {
        $create = self::getContainer()->get(CreateCategoryHandler::class);
        $create('Print');
        $create('Sticker');
        $create('Zine', '#A3485A');

        $categories = self::getContainer()->get(ListCategoriesHandler::class)();

        self::assertSame(
            ['Print' => Category::PALETTE[0], 'Sticker' => Category::PALETTE[1], 'Zine' => '#a3485a'],
            array_column($categories, 'color', 'name'),
        );
    }

    public function testNamesAreUniqueCaseInsensitiveAtCreationAndEdition(): void
    {
        $create = self::getContainer()->get(CreateCategoryHandler::class);
        $create('Print');
        $sticker = (string) $create('Sticker')->id();
        $update = self::getContainer()->get(UpdateCategoryHandler::class);

        DomainExceptions::assertThrown(new CategoryAlreadyExists('PRINT'), static fn () => $update($sticker, 'PRINT', '#2f7f7a'));
        DomainExceptions::assertThrown(new CategoryAlreadyExists('print'), static fn () => $create(' print '));
    }

    public function testProductsCarryTheirCategoryAndAreSortedByCategoryThenName(): void
    {
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print')->id();
        $sticker = (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker')->id();
        $create = self::getContainer()->get(CreateProductHandler::class);
        self::createProduct('Mousse', 400, categoryId: $sticker);
        $forest = self::createProduct('Forêt', 1_500, categoryId: $print);
        self::createProduct('Aquarelle', 12_000);

        $products = self::getContainer()->get(ListProductsHandler::class)();
        self::assertSame(['Aquarelle', 'Print Forêt', 'Sticker Mousse'], array_column($products, 'displayName'));
        self::assertSame(['Miscellaneous', 'Print', 'Sticker'], array_column($products, 'categoryName'));

        self::getContainer()->get(UpdateCategoryHandler::class)($print, 'Affiche', '#4f6d8f');
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct((string) $forest, 'Forêt', 1_500, [], $sticker));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $products = self::getContainer()->get(ListProductsHandler::class)();
        self::assertContains('Sticker Forêt', array_column($products, 'displayName'));
    }
}
