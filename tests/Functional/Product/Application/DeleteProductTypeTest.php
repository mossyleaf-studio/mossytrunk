<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Discount\Domain\Exception\OnlyEligibleType;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\DeleteProductType\DeleteProductTypeHandler;
use App\Product\Application\ListProductTypes\ListProductTypesHandler;
use App\Product\Domain\Exception\TypeStillUsed;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DeleteProductTypeTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testATypeUsedByAProductIsKept(): void
    {
        $sticker = $this->type('Sticker');
        self::createProduct('Mousse', 400, typeId: $sticker);

        $this->expectException(TypeStillUsed::class);
        self::getContainer()->get(DeleteProductTypeHandler::class)($sticker);
    }

    public function testDeletingATypeWithdrawsItFromDiscounts(): void
    {
        $print = $this->type('Print');
        $sticker = $this->type('Sticker');
        $mousse = self::createProduct('Mousse', 400, typeId: $sticker);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Print et sticker', 1_500, DiscountRules::type($print, 1), DiscountRules::product($mousse, 1)));

        self::getContainer()->get(DeleteProductTypeHandler::class)($print);

        self::assertSame(['Sticker'], array_column(self::getContainer()->get(ListProductTypesHandler::class)(), 'name'));
        $rules = self::getContainer()->get(ListDiscountRulesHandler::class)();
        self::assertSame(['Sticker Mousse'], DiscountRules::names($rules[0]));
    }

    public function testATypeThatIsTheOnlyConditionOfADiscountIsKept(): void
    {
        $print = $this->type('Print');
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('2 prints', 2_500, DiscountRules::type($print, 2)));

        $this->expectException(OnlyEligibleType::class);
        self::getContainer()->get(DeleteProductTypeHandler::class)($print);
    }

    private function type(string $name): string
    {
        return (string) self::getContainer()->get(CreateProductTypeHandler::class)($name)->id();
    }
}
