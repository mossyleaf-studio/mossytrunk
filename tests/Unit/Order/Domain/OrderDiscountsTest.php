<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\OrderDiscounts;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderDiscountsTest extends TestCase
{
    public function testRuleDiscountsExplainAGapWithinTheToleranceElseItIsOneLabelledDiscount(): void
    {
        $rule = new AppliedDiscount('Lot', Money::cents(399), new Ulid());
        $free = new AppliedDiscount('Lot', Money::zero(), new Ulid());

        self::assertSame([$rule], OrderDiscounts::explaining(Money::cents(401), [$rule], 'Remise SumUp'));
        foreach ([[402, [$rule]], [100, []], [1, []], [-1, [$free]]] as [$gap, $rules]) {
            self::assertEquals([new AppliedDiscount('Remise SumUp', Money::cents($gap))], OrderDiscounts::explaining(Money::cents($gap), $rules, 'Remise SumUp'));
        }
    }

    public function testALabelledDiscountIsAddedToTheOneAlreadyThere(): void
    {
        $existing = [new AppliedDiscount('Remise SumUp', Money::cents(100)), new AppliedDiscount('Lot', Money::cents(50), new Ulid())];

        $stored = OrderDiscounts::withLabelled($existing, 'Remise SumUp', Money::cents(30));

        self::assertSame([130, 50], self::amounts($stored));
    }

    public function testALabelledDiscountIsAppendedWhenNoneCarriesItsLabel(): void
    {
        $rule = new AppliedDiscount('Remise SumUp', Money::cents(100), new Ulid());

        $stored = OrderDiscounts::withLabelled([$rule], 'Remise SumUp', Money::cents(30));

        self::assertSame([100, 30], self::amounts($stored));
    }

    public function testTheGapOfASplitIsKeptNextToTheRuleDiscountsThatExplainIt(): void
    {
        $existing = [new AppliedDiscount('Remise SumUp', Money::cents(100))];
        $rule = new AppliedDiscount('Lot', Money::cents(399), new Ulid());

        self::assertSame([100, 399], self::amounts(OrderDiscounts::withGap($existing, Money::cents(400), [$rule], 'Remise SumUp')));
        self::assertSame([500], self::amounts(OrderDiscounts::withGap($existing, Money::cents(400), [], 'Remise SumUp')));
    }

    public function testEveryRuleDiscountThatExplainsAGapIsKept(): void
    {
        $first = new AppliedDiscount('Lot', Money::cents(200), new Ulid());
        $second = new AppliedDiscount('Pack', Money::cents(199), new Ulid());

        self::assertSame([200, 199], self::amounts(OrderDiscounts::withGap([], Money::cents(400), [$first, $second], 'Remise SumUp')));
    }

    public function testWithdrawingAManualDiscountKeepsTheOthersInOrder(): void
    {
        $rule = new Ulid();
        $first = new AppliedDiscount('Cadeau', Money::cents(100), $rule, DiscountAction::amountOff(Money::cents(100)));
        $second = new AppliedDiscount('Ami', Money::cents(50), new Ulid(), DiscountAction::amountOff(Money::cents(50)));

        self::assertSame([$second], OrderDiscounts::without([$first, $second], $rule));
    }

    /**
     * @param list<AppliedDiscount> $discounts
     *
     * @return list<int>
     */
    private static function amounts(array $discounts): array
    {
        return array_map(static fn (AppliedDiscount $discount): int => $discount->amount->amount(), $discounts);
    }
}
