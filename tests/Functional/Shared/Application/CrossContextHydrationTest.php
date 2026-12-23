<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Application;

use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\CreateFormat\CreateFormat;
use App\Design\Application\CreateFormat\CreateFormatHandler;
use App\Design\Application\DeleteFormat\DeleteFormatHandler;
use App\Design\Domain\Design;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Domain\DiscountRule;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\DeleteCategory\DeleteCategoryHandler;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CrossContextHydrationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $unusedFormat;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $sticker = $this->category('Sticker');
        $fox = self::createProduct('Fox', 400, categoryId: $sticker);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Fox lot', 1_000, DiscountRules::product($fox, 2)));
        $glossy = $this->format('Brillant', $sticker);
        $this->unusedFormat = $this->format('Mat', $sticker);
        self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Forêt', null, null, [$glossy]));
    }

    public function testRenamingAVariantOfAnUntargetedCategoryHydratesNoRuleNorDesign(): void
    {
        $print = $this->category('Print', ['A4']);
        self::createProduct('Poster', 1_500, variants: ['A4'], categoryId: $print);
        $this->forgetEverything();

        self::getContainer()->get(RenameCategoryVariantHandler::class)($print, 'A4', 'A5');

        $this->assertNothingHydrated();
    }

    public function testDeletingAnUnusedCategoryHydratesNoRuleNorDesign(): void
    {
        $print = $this->category('Print');
        $this->forgetEverything();

        self::getContainer()->get(DeleteCategoryHandler::class)($print);

        $this->assertNothingHydrated();
    }

    public function testDeletingAnUnusedFormatHydratesNoDesign(): void
    {
        $this->forgetEverything();

        self::getContainer()->get(DeleteFormatHandler::class)($this->unusedFormat);

        $this->assertNothingHydrated();
    }

    private function forgetEverything(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
    }

    private function assertNothingHydrated(): void
    {
        $identityMap = self::getContainer()->get(EntityManagerInterface::class)->getUnitOfWork()->getIdentityMap();

        self::assertSame([], $identityMap[DiscountRule::class] ?? []);
        self::assertSame([], $identityMap[Design::class] ?? []);
    }

    /**
     * @param list<string> $variants
     */
    private function category(string $name, array $variants = []): string
    {
        return (string) self::getContainer()->get(CreateCategoryHandler::class)($name, variants: $variants)->id();
    }

    private function format(string $name, string $category): string
    {
        return (string) self::getContainer()->get(CreateFormatHandler::class)(new CreateFormat($name, $category, 400, []))->id();
    }
}
