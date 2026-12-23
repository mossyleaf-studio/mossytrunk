<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\CreateFormat\CreateFormat;
use App\Design\Application\CreateFormat\CreateFormatHandler;
use App\Design\Domain\Design;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\Format;
use App\Design\Domain\FormatRepository;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountRuleRepository;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Domain\CategoryRepository;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class TargetedAggregatesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testRulesAreFoundThroughTheProductsAndCategoriesTheyTarget(): void
    {
        $print = $this->category('Print');
        $sticker = $this->category('Sticker');
        $fox = self::createProduct('Fox', 400, categoryId: $sticker);
        $owl = self::createProduct('Owl', 400, categoryId: $sticker);
        $create = self::getContainer()->get(CreateDiscountRuleHandler::class);
        $create(DiscountRules::fixedPrice('Fox lot', 1_000, DiscountRules::product($fox, 2)));
        $create(DiscountRules::fixedPrice('Print lot', 1_000, DiscountRules::category($print, 2)));
        $create(DiscountRules::fixedPrice('Mixed lot', 1_000, DiscountRules::anyOf(1, DiscountRules::productTarget($owl), DiscountRules::categoryTarget($sticker))));
        $rules = self::getContainer()->get(DiscountRuleRepository::class);

        self::assertSame(['Fox lot'], $this->names($rules->targeting([Ulid::fromString($fox)])));
        self::assertSame(['Print lot'], $this->names($rules->targeting([Ulid::fromString($print)])));
        self::assertSame(['Fox lot', 'Mixed lot'], $this->names($rules->targeting([Ulid::fromString($fox), Ulid::fromString($sticker)])));
        self::assertSame([], $rules->targeting([]));
        self::assertSame([], $rules->targeting([new Ulid()]));
    }

    public function testARuleFoundThroughOneTargetKeepsAllItsConditions(): void
    {
        $sticker = $this->category('Sticker');
        $fox = self::createProduct('Fox', 400, categoryId: $sticker);
        $owl = self::createProduct('Owl', 400, categoryId: $sticker);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Duo', 700, DiscountRules::product($fox, 1), DiscountRules::product($owl, 1)));

        $rules = self::getContainer()->get(DiscountRuleRepository::class)->targeting([Ulid::fromString($fox)]);

        self::assertCount(2, $rules[0]->conditions());
    }

    public function testDesignsAreFoundThroughTheCategoryOfTheirFormats(): void
    {
        $print = $this->category('Print');
        $sticker = $this->category('Sticker');
        $card = $this->format('Carte', $print);
        $glossy = $this->format('Brillant', $sticker);
        $mat = $this->format('Mat', $sticker);
        $create = self::getContainer()->get(CreateDesignHandler::class);
        $create(new CreateDesign('Forêt', null, null, [(string) $card->id(), (string) $glossy->id()]));
        $create(new CreateDesign('Rivière', null, null, [(string) $glossy->id()]));
        $designs = self::getContainer()->get(DesignRepository::class);
        $stickerCategory = self::getContainer()->get(CategoryRepository::class)->get(Ulid::fromString($sticker));

        self::assertSame(['Forêt', 'Rivière'], $this->designNames($designs->usingCategory($stickerCategory)));
        $forest = array_find($designs->usingCategory($stickerCategory), static fn (Design $design): bool => 'Forêt' === $design->name());
        self::assertCount(2, $forest?->renditions() ?? [], 'the designs keep their other renditions');
        self::assertSame(2, $designs->countDeclinedOn($glossy));
        self::assertSame(1, $designs->countDeclinedOn($card));
        self::assertSame(0, $designs->countDeclinedOn($mat));
    }

    private function category(string $name): string
    {
        return (string) self::getContainer()->get(CreateCategoryHandler::class)($name)->id();
    }

    private function format(string $name, string $category): Format
    {
        return self::getContainer()->get(FormatRepository::class)->get(
            self::getContainer()->get(CreateFormatHandler::class)(new CreateFormat($name, $category, 400, []))->id(),
        );
    }

    /**
     * @param list<DiscountRule> $rules
     *
     * @return list<string>
     */
    private function names(array $rules): array
    {
        $names = array_map(static fn (DiscountRule $rule): string => $rule->name(), $rules);
        sort($names);

        return $names;
    }

    /**
     * @param list<Design> $designs
     *
     * @return list<string>
     */
    private function designNames(array $designs): array
    {
        $names = array_map(static fn (Design $design): string => $design->name(), $designs);
        sort($names);

        return $names;
    }
}
