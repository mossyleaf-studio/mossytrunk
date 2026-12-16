<?php

declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Persistence;

use App\Application\Design\CreateDesign\CreateDesign;
use App\Application\Design\CreateDesign\CreateDesignHandler;
use App\Application\Design\CreateGabarit\CreateGabarit;
use App\Application\Design\CreateGabarit\CreateGabaritHandler;
use App\Application\Discount\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Application\Product\CreateProductType\CreateProductTypeHandler;
use App\Domain\Design\Design;
use App\Domain\Design\DesignRepository;
use App\Domain\Design\Gabarit;
use App\Domain\Design\GabaritRepository;
use App\Domain\Discount\DiscountRule;
use App\Domain\Discount\DiscountRuleRepository;
use App\Domain\Product\ProductTypeRepository;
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

    public function testRulesAreFoundThroughTheProductsAndTypesTheyTarget(): void
    {
        $print = $this->type('Print');
        $sticker = $this->type('Sticker');
        $fox = self::createProduct('Fox', 400, typeId: $sticker);
        $owl = self::createProduct('Owl', 400, typeId: $sticker);
        $create = self::getContainer()->get(CreateDiscountRuleHandler::class);
        $create(DiscountRules::fixedPrice('Fox lot', 1_000, DiscountRules::product($fox, 2)));
        $create(DiscountRules::fixedPrice('Print lot', 1_000, DiscountRules::type($print, 2)));
        $create(DiscountRules::fixedPrice('Mixed lot', 1_000, DiscountRules::anyOf(1, DiscountRules::productTarget($owl), DiscountRules::typeTarget($sticker))));
        $rules = self::getContainer()->get(DiscountRuleRepository::class);

        self::assertSame(['Fox lot'], $this->names($rules->targeting([Ulid::fromString($fox)])));
        self::assertSame(['Print lot'], $this->names($rules->targeting([Ulid::fromString($print)])));
        self::assertSame(['Fox lot', 'Mixed lot'], $this->names($rules->targeting([Ulid::fromString($fox), Ulid::fromString($sticker)])));
        self::assertSame([], $rules->targeting([]));
        self::assertSame([], $rules->targeting([new Ulid()]));
    }

    public function testARuleFoundThroughOneTargetKeepsAllItsConditions(): void
    {
        $sticker = $this->type('Sticker');
        $fox = self::createProduct('Fox', 400, typeId: $sticker);
        $owl = self::createProduct('Owl', 400, typeId: $sticker);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Duo', 700, DiscountRules::product($fox, 1), DiscountRules::product($owl, 1)));

        $rules = self::getContainer()->get(DiscountRuleRepository::class)->targeting([Ulid::fromString($fox)]);

        self::assertCount(2, $rules[0]->conditions());
    }

    public function testDesignsAreFoundThroughTheTypeOfTheirGabarits(): void
    {
        $print = $this->type('Print');
        $sticker = $this->type('Sticker');
        $card = $this->gabarit('Carte', $print);
        $glossy = $this->gabarit('Brillant', $sticker);
        $mat = $this->gabarit('Mat', $sticker);
        $create = self::getContainer()->get(CreateDesignHandler::class);
        $create(new CreateDesign('Forêt', null, null, [(string) $card->id(), (string) $glossy->id()]));
        $create(new CreateDesign('Rivière', null, null, [(string) $glossy->id()]));
        $designs = self::getContainer()->get(DesignRepository::class);
        $stickerType = self::getContainer()->get(ProductTypeRepository::class)->get(Ulid::fromString($sticker));

        self::assertSame(['Forêt', 'Rivière'], $this->designNames($designs->usingType($stickerType)));
        $forest = array_find($designs->usingType($stickerType), static fn (Design $design): bool => 'Forêt' === $design->name());
        self::assertCount(2, $forest?->declinations() ?? [], 'the designs keep their other declinations');
        self::assertSame(2, $designs->countDeclinedOn($glossy));
        self::assertSame(1, $designs->countDeclinedOn($card));
        self::assertSame(0, $designs->countDeclinedOn($mat));
    }

    private function type(string $name): string
    {
        return (string) self::getContainer()->get(CreateProductTypeHandler::class)($name)->id();
    }

    private function gabarit(string $name, string $type): Gabarit
    {
        return self::getContainer()->get(GabaritRepository::class)->get(
            self::getContainer()->get(CreateGabaritHandler::class)(new CreateGabarit($name, $type, 400, []))->id(),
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
