<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Discount;

use App\Application\Discount\DiscountTargets;
use App\Domain\Discount\DiscountConditions;
use App\Domain\Discount\DiscountRule;
use App\Domain\Discount\DiscountTrigger;
use App\Domain\Discount\TargetKind;
use App\Domain\Product\Product;
use App\Domain\Shared\DiscountAction;
use App\Domain\Shared\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;

final class DiscountConditionsTest extends TestCase
{
    private Product $sticker;
    private Product $holo;
    private DiscountRule $rule;

    protected function setUp(): void
    {
        $this->sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $this->holo = Product::create(TestWorkspace::get(), 'HOLO', 'Holo', Money::cents(600), TestProductType::get(), TestMoment::get());
        $this->rule = DiscountRule::create(TestWorkspace::get(), 'Remise', [DiscountTargets::on(1, $this->sticker)], DiscountAction::fixedPrice(Money::cents(1_000)));
    }

    public function testAnAutomaticRuleNeverLosesItsLastCondition(): void
    {
        $conditions = new DiscountConditions(new ArrayCollection($this->rule->conditions()), DiscountTrigger::automatic());

        self::assertTrue($conditions->onlyTargets(TargetKind::Product, $this->sticker->id()));
        self::assertFalse($conditions->onlyTargets(TargetKind::Product, $this->holo->id()));
        self::assertFalse($conditions->lacksAny());

        $conditions->withdraw(TargetKind::Product, $this->sticker->id());

        self::assertTrue($conditions->lacksAny());
    }

    public function testAManualRuleIsNeverProtected(): void
    {
        $conditions = new DiscountConditions(new ArrayCollection(), DiscountTrigger::manual());

        self::assertFalse($conditions->onlyTargets(TargetKind::Product, $this->sticker->id()));
        self::assertFalse($conditions->lacksAny());
    }

    public function testReplacingAProductMergesIntoTheConditionAlreadyOnIt(): void
    {
        $rule = DiscountRule::create(TestWorkspace::get(), 'Remise', [DiscountTargets::on(1, $this->sticker), DiscountTargets::on(2, $this->holo)], DiscountAction::fixedPrice(Money::cents(1_000)));
        $conditions = new DiscountConditions(new ArrayCollection($rule->conditions()), DiscountTrigger::automatic());

        $conditions->replaceProduct($this->sticker->id(), null, $this->holo->id(), null, $this->holo->variants());

        self::assertCount(1, $conditions->all());
        self::assertSame(3, $conditions->all()[0]->quantity());
    }
}
