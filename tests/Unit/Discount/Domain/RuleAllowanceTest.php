<?php

declare(strict_types=1);

namespace App\Tests\Unit\Discount\Domain;

use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\Exception\TooManyDiscountRules;
use App\Discount\Domain\Exception\TooManyDiscountTargets;
use App\Discount\Domain\RuleAllowance;
use App\Discount\Domain\TargetSpec;
use App\Shared\Domain\DiscountAction;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class RuleAllowanceTest extends TestCase
{
    public function testTheTwoHundredthRuleIsTheLast(): void
    {
        RuleAllowance::assertRoomBeside(199);

        DomainExceptions::assertThrown(new TooManyDiscountRules(200), static fn () => RuleAllowance::assertRoomBeside(200));
    }

    public function testARuleTargetsFiftyProductsAtMostOverItsConditions(): void
    {
        $condition = static fn (int $targets): ConditionSpec => new ConditionSpec(1, array_map(static fn (): TargetSpec => TargetSpec::product(new Ulid(), 'P'), range(1, $targets)));
        $rule = DiscountRule::create(TestWorkspace::get(), 'Lot', [$condition(30), $condition(20)], DiscountAction::percentOff(500));

        DomainExceptions::assertThrown(new TooManyDiscountTargets(50), static fn () => $rule->redefine('Lot', [$condition(30), $condition(21)], DiscountAction::percentOff(500)));
        self::assertCount(2, $rule->conditions());
    }
}
