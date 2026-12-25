<?php

declare(strict_types=1);

namespace App\Tests\Unit\Discount\Domain;

use App\Discount\Application\DiscountTargets;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountTrigger;
use App\Discount\Domain\TargetScope;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantSide;
use App\Tests\Support\ConditionUnits;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class DiscountFormatTargetTest extends TestCase
{
    private Category $print;

    private Product $forest;

    protected function setUp(): void
    {
        $this->print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $this->print->defineVariants(['15x15', '8x8']);
        $this->forest = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $this->print, TestMoment::get(), ['15x15 · vert', '15x15 · rouge', '8x8 · vert']);
    }

    public function testAFormatCoversEveryCombinationAndACombinationOnlyItself(): void
    {
        $format = $this->rule(DiscountTargets::on(1, $this->print, '15x15'))->conditions()[0];
        $combination = $this->rule(DiscountTargets::on(1, $this->print, '15X15 · vert'))->conditions()[0];

        self::assertTrue(ConditionUnits::matches($format, $this->forest->id(), $this->print->id(), '15x15 · vert'));
        self::assertTrue(ConditionUnits::matches($format, $this->forest->id(), $this->print->id(), '15x15 · rouge'));
        self::assertFalse(ConditionUnits::matches($format, $this->forest->id(), $this->print->id(), '8x8 · vert'));
        self::assertTrue(ConditionUnits::matches($combination, $this->forest->id(), $this->print->id(), '15x15 · vert'));
        self::assertFalse(ConditionUnits::matches($combination, $this->forest->id(), $this->print->id(), '15x15 · rouge'));
    }

    public function testRenamingAFormatReachesTheCombinationsOfTheConditions(): void
    {
        $rule = $this->rule(DiscountTargets::on(1, $this->print, '15x15 · vert'), DiscountTargets::on(1, $this->forest, '15x15'));

        self::assertTrue($rule->usesVariant(new TargetScope($this->print->id(), [$this->forest->id()]), '15x15', VariantSide::Format));
        self::assertFalse($rule->usesVariant(new TargetScope($this->print->id(), [$this->forest->id()]), '8x8', VariantSide::Format));
        $rule->renameVariant(new TargetScope($this->print->id(), [$this->forest->id()]), '15x15', 'Carré', VariantSide::Format);

        self::assertSame(['Carré · vert', 'Carré'], array_map(static fn ($condition): ?string => $condition->targets()[0]->variant(), $rule->conditions()));
    }

    public function testRenamingAFormatRenamesTheConditionsOfItsCategoryOnly(): void
    {
        $shirts = Category::create(TestWorkspace::get(), 'T-shirt', 'TSH');
        $shirts->defineVariants(['15x15']);
        $shirt = Product::create(TestWorkspace::get(), 'TSH-MOU', 'Mousse', Money::cents(2_000), $shirts, TestMoment::get(), ['15x15']);
        $rule = $this->rule(DiscountTargets::on(1, $this->print, '15x15'), DiscountTargets::on(1, $this->forest, '15x15'), DiscountTargets::on(1, $shirts, '15x15'), DiscountTargets::on(1, $shirt, '15x15'));

        $rule->renameVariant(new TargetScope($this->print->id(), [$this->forest->id()]), '15X15', 'Grand', VariantSide::Format);

        self::assertSame(['Grand', 'Grand', '15x15', '15x15'], array_map(static fn ($condition): ?string => $condition->targets()[0]->variant(), $rule->conditions()));
    }

    public function testARuleUsesAVariantThroughACategoryOrAProductCondition(): void
    {
        $shirts = Category::create(TestWorkspace::get(), 'T-shirt', 'TSH');
        $shirts->defineVariants(['38']);
        $onCategory = $this->rule(DiscountTargets::on(1, $this->print, '8x8'));
        $onProduct = $this->rule(DiscountTargets::on(1, $this->forest, '15x15 · vert'), DiscountTargets::on(1, $shirts, '38'));
        $withoutVariant = $this->rule(DiscountTargets::on(1, $this->print), DiscountTargets::on(1, $this->forest));
        $scope = new TargetScope($this->print->id(), [$this->forest->id()]);

        self::assertTrue($onCategory->usesVariant(new TargetScope($this->print->id(), []), '8X8', VariantSide::Format));
        self::assertFalse($onCategory->usesVariant($scope, '15x15', VariantSide::Format));
        self::assertFalse($onCategory->usesVariant(new TargetScope($this->print->id(), [], ['8x8']), '8x8', VariantSide::Format));
        self::assertTrue($onProduct->usesVariant($scope, 'Vert', VariantSide::Option));
        self::assertFalse($onProduct->usesVariant($scope, '38', VariantSide::Option));
        self::assertTrue($onProduct->usesVariant(new TargetScope($shirts->id(), []), '38', VariantSide::Option));
        self::assertFalse($withoutVariant->usesVariant($scope, 'vert', VariantSide::Option));
    }

    public function testACombinationBlocksOnlyTheSideItNames(): void
    {
        $owl = Product::create(TestWorkspace::get(), 'PRI-HIB', 'Hibou', Money::cents(1_500), $this->print, TestMoment::get(), ['8x8 · mat', '15x15 · 8x8']);
        $scope = new TargetScope(null, [$owl->id()]);
        $matte = $this->rule(DiscountTargets::on(1, $owl, '8x8 · mat'));
        $small = $this->rule(DiscountTargets::on(1, $owl, '15x15 · 8x8'));

        self::assertFalse($matte->usesVariant($scope, '8X8', VariantSide::Option));
        self::assertTrue($matte->usesVariant($scope, 'Mat', VariantSide::Option));
        self::assertTrue($matte->usesVariant($scope, '8x8', VariantSide::Format));
        self::assertFalse($small->usesVariant($scope, '8x8', VariantSide::Format));
        self::assertTrue($small->usesVariant($scope, '15X15', VariantSide::Format));
    }

    public function testAFormatConditionFollowsAMoveToAProductSellingThatFormat(): void
    {
        $other = Product::create(TestWorkspace::get(), 'PRI-LAC', 'Lac', Money::cents(1_500), $this->print, TestMoment::get(), ['15x15 · bleu']);
        $rule = $this->rule(DiscountTargets::on(1, $this->forest, '15x15'));

        $rule->replaceProduct($this->forest->id(), $this->forest->displayName(), '8x8 · vert', $other->id(), null, $other->variants());

        self::assertSame('15x15', $rule->conditions()[0]->targets()[0]->variant());
        self::assertTrue(ConditionUnits::matches($rule->conditions()[0], $other->id(), $this->print->id(), '15x15 · bleu'));
    }

    private function rule(ConditionSpec ...$conditions): DiscountRule
    {
        return DiscountRule::create(TestWorkspace::get(), 'Remise', array_values($conditions), DiscountAction::fixedPrice(Money::cents(1_000)), null, DiscountTrigger::Automatic);
    }
}
