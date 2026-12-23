<?php

declare(strict_types=1);

namespace App\Tests\Unit\Discount\Domain;

use App\Design\Domain\Format;
use App\Discount\Application\DiscountTargets;
use App\Discount\Domain\BasketLine;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\DiscountCalculator;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\Exception\OnlyEligibleFormat;
use App\Product\Domain\Category;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class FormatTargetTest extends TestCase
{
    private Category $sticker;
    private Format $holo;

    protected function setUp(): void
    {
        $this->sticker = Category::create(TestWorkspace::get(), 'Sticker', 'STI');
        $this->holo = Format::create(TestWorkspace::get(), 'holo', $this->sticker, Money::cents(400));
    }

    public function testAFormatConditionPicksOnlyItsProductsAndBeforeTheirCategory(): void
    {
        $rule = $this->rule([DiscountTargets::on(1, $this->sticker), new ConditionSpec(1, [DiscountTargets::format($this->holo)])]);
        $plain = new BasketLine(new Ulid(), Money::cents(400), 1, $this->sticker->id());
        $holo = new BasketLine(new Ulid(), Money::cents(600), 1, $this->sticker->id(), formatId: $this->holo->id());
        $calculator = new DiscountCalculator();
        $now = new \DateTimeImmutable('2026-07-10');

        self::assertCount(1, $calculator->calculate([$holo, $plain], [$rule], $now));
        self::assertSame([], $calculator->calculate([$plain, $plain], [$rule], $now));
    }

    public function testAFormatCanBeWithdrawnUnlessItIsTheOnlyCondition(): void
    {
        $rule = $this->rule([DiscountTargets::on(1, $this->sticker), new ConditionSpec(1, [DiscountTargets::format($this->holo)])]);
        $rule->withdrawFormat($this->holo->id(), 'holo');

        self::assertCount(1, $rule->conditions());
        self::assertFalse($this->rule([new ConditionSpec(1, [DiscountTargets::format($this->holo)])])->usesVariant($this->sticker->id(), [], 'holo'));
        DomainExceptions::assertThrown(
            new OnlyEligibleFormat('Remise', 'holo'),
            fn () => $this->rule([new ConditionSpec(1, [DiscountTargets::format($this->holo)])])->withdrawFormat($this->holo->id(), 'holo'),
        );
    }

    /**
     * @param list<ConditionSpec> $conditions
     */
    private function rule(array $conditions): DiscountRule
    {
        return DiscountRule::create(TestWorkspace::get(), 'Remise', $conditions, DiscountAction::amountOff(Money::cents(100)));
    }
}
