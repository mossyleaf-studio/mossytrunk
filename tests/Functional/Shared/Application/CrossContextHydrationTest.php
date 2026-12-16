<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Application;

use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\CreateGabarit\CreateGabarit;
use App\Design\Application\CreateGabarit\CreateGabaritHandler;
use App\Design\Application\DeleteGabarit\DeleteGabaritHandler;
use App\Design\Domain\Design;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Domain\DiscountRule;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\DeleteProductType\DeleteProductTypeHandler;
use App\Product\Application\Variants\RenameTypeVariantHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CrossContextHydrationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $unusedGabarit;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $sticker = $this->type('Sticker');
        $fox = self::createProduct('Fox', 400, typeId: $sticker);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Fox lot', 1_000, DiscountRules::product($fox, 2)));
        $glossy = $this->gabarit('Brillant', $sticker);
        $this->unusedGabarit = $this->gabarit('Mat', $sticker);
        self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Forêt', null, null, [$glossy]));
    }

    public function testRenamingAVariantOfAnUntargetedTypeHydratesNoRuleNorDesign(): void
    {
        $print = $this->type('Print', ['A4']);
        self::createProduct('Poster', 1_500, variants: ['A4'], typeId: $print);
        $this->forgetEverything();

        self::getContainer()->get(RenameTypeVariantHandler::class)($print, 'A4', 'A5');

        $this->assertNothingHydrated();
    }

    public function testDeletingAnUnusedTypeHydratesNoRuleNorDesign(): void
    {
        $print = $this->type('Print');
        $this->forgetEverything();

        self::getContainer()->get(DeleteProductTypeHandler::class)($print);

        $this->assertNothingHydrated();
    }

    public function testDeletingAnUnusedGabaritHydratesNoDesign(): void
    {
        $this->forgetEverything();

        self::getContainer()->get(DeleteGabaritHandler::class)($this->unusedGabarit);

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
    private function type(string $name, array $variants = []): string
    {
        return (string) self::getContainer()->get(CreateProductTypeHandler::class)($name, variants: $variants)->id();
    }

    private function gabarit(string $name, string $type): string
    {
        return (string) self::getContainer()->get(CreateGabaritHandler::class)(new CreateGabarit($name, $type, 400, []))->id();
    }
}
