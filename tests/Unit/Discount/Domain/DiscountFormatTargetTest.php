<?php

declare(strict_types=1);

namespace App\Tests\Unit\Discount\Domain;

use App\Discount\Application\DiscountTargets;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountTrigger;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantSide;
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

        self::assertTrue($format->matches($this->forest->id(), $this->print->id(), '15x15 · vert'));
        self::assertTrue($format->matches($this->forest->id(), $this->print->id(), '15x15 · rouge'));
        self::assertFalse($format->matches($this->forest->id(), $this->print->id(), '8x8 · vert'));
        self::assertTrue($combination->matches($this->forest->id(), $this->print->id(), '15x15 · vert'));
        self::assertFalse($combination->matches($this->forest->id(), $this->print->id(), '15x15 · rouge'));
    }

    public function testRenamingAFormatReachesTheCombinationsOfTheConditions(): void
    {
        $rule = $this->rule(DiscountTargets::on(1, $this->print, '15x15 · vert'), DiscountTargets::on(1, $this->forest, '15x15'));

        self::assertTrue($rule->usesVariant($this->print->id(), [$this->forest->id()], '15x15'));
        self::assertFalse($rule->usesVariant($this->print->id(), [$this->forest->id()], '8x8'));
        $rule->renameVariant($this->print->id(), [$this->forest->id()], '15x15', 'Carré', VariantSide::Format);

        self::assertSame(['Carré · vert', 'Carré'], array_map(static fn ($condition): ?string => $condition->targets()[0]->variant(), $rule->conditions()));
    }

    public function testRenamingAFormatRenamesTheConditionsOfItsCategoryOnly(): void
    {
        $shirts = Category::create(TestWorkspace::get(), 'T-shirt', 'TSH');
        $shirts->defineVariants(['15x15']);
        $shirt = Product::create(TestWorkspace::get(), 'TSH-MOU', 'Mousse', Money::cents(2_000), $shirts, TestMoment::get(), ['15x15']);
        $rule = $this->rule(DiscountTargets::on(1, $this->print, '15x15'), DiscountTargets::on(1, $this->forest, '15x15'), DiscountTargets::on(1, $shirts, '15x15'), DiscountTargets::on(1, $shirt, '15x15'));

        $rule->renameVariant($this->print->id(), [$this->forest->id()], '15X15', 'Grand', VariantSide::Format);

        self::assertSame(['Grand', 'Grand', '15x15', '15x15'], array_map(static fn ($condition): ?string => $condition->targets()[0]->variant(), $rule->conditions()));
    }

    public function testAFormatConditionFollowsAMoveToAProductSellingThatFormat(): void
    {
        $other = Product::create(TestWorkspace::get(), 'PRI-LAC', 'Lac', Money::cents(1_500), $this->print, TestMoment::get(), ['15x15 · bleu']);
        $rule = $this->rule(DiscountTargets::on(1, $this->forest, '15x15'));

        $rule->replaceProduct($this->forest->id(), $this->forest->displayName(), '8x8 · vert', $other->id(), null, $other->variants());

        self::assertSame('15x15', $rule->conditions()[0]->targets()[0]->variant());
        self::assertTrue($rule->conditions()[0]->matches($other->id(), $this->print->id(), '15x15 · bleu'));
    }

    private function rule(ConditionSpec ...$conditions): DiscountRule
    {
        return DiscountRule::create(TestWorkspace::get(), 'Remise', array_values($conditions), DiscountAction::fixedPrice(Money::cents(1_000)), null, DiscountTrigger::Automatic);
    }
}
