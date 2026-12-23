<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Discount\Domain\Exception\OnlyEligibleCategory;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\DeleteCategory\DeleteCategoryHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Domain\Exception\CategoryStillUsed;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DeleteCategoryTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testACategoryUsedByAProductIsKept(): void
    {
        $sticker = $this->category('Sticker');
        self::createProduct('Mousse', 400, categoryId: $sticker);

        $this->expectException(CategoryStillUsed::class);
        self::getContainer()->get(DeleteCategoryHandler::class)($sticker);
    }

    public function testDeletingACategoryWithdrawsItFromDiscounts(): void
    {
        $print = $this->category('Print');
        $sticker = $this->category('Sticker');
        $mousse = self::createProduct('Mousse', 400, categoryId: $sticker);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Print et sticker', 1_500, DiscountRules::category($print, 1), DiscountRules::product($mousse, 1)));

        self::getContainer()->get(DeleteCategoryHandler::class)($print);

        self::assertSame(['Sticker'], array_column(self::getContainer()->get(ListCategoriesHandler::class)(), 'name'));
        $rules = self::getContainer()->get(ListDiscountRulesHandler::class)();
        self::assertSame(['Sticker Mousse'], DiscountRules::names($rules[0]));
    }

    public function testACategoryThatIsTheOnlyConditionOfADiscountIsKept(): void
    {
        $print = $this->category('Print');
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('2 prints', 2_500, DiscountRules::category($print, 2)));

        $this->expectException(OnlyEligibleCategory::class);
        self::getContainer()->get(DeleteCategoryHandler::class)($print);
    }

    private function category(string $name): string
    {
        return (string) self::getContainer()->get(CreateCategoryHandler::class)($name)->id();
    }
}
