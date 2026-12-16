<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Discount\AppliedDiscount;
use App\Domain\Shared\Money;

final class OrderDiscounts
{
    private const int IMPORT_ROUNDING_TOLERANCE_CENTS = 2;

    /**
     * @param list<AppliedDiscount> $discounts
     *
     * @return list<array{label: string, amount: int, ruleId: ?string, manual?: array{kind: string, value: int}, covers?: list<array{productId: string, variant: ?string, quantity: int}>}>
     */
    public static function stored(array $discounts): array
    {
        return array_map(static fn (AppliedDiscount $discount): array => $discount->stored(), $discounts);
    }

    /**
     * @param list<AppliedDiscount> $discounts
     *
     * @return list<array{label: string, amount: int, ruleId: ?string, manual?: array{kind: string, value: int}, covers?: list<array{productId: string, variant: ?string, quantity: int}>}>
     */
    public static function withLabelled(array $discounts, string $label, Money $amount): array
    {
        $added = false;
        foreach ($discounts as $index => $discount) {
            if (!$added && null === $discount->ruleId && $label === $discount->label) {
                $discounts[$index] = new AppliedDiscount($label, $discount->amount->add($amount));
                $added = true;
            }
        }

        return self::stored($added ? $discounts : [...$discounts, new AppliedDiscount($label, $amount)]);
    }

    /**
     * @param list<AppliedDiscount> $ruleDiscounts
     *
     * @return list<AppliedDiscount>
     */
    public static function explaining(Money $gap, array $ruleDiscounts, string $label): array
    {
        $rounding = abs($gap->subtract(AppliedDiscount::total($ruleDiscounts))->amount());

        return [] !== $ruleDiscounts && $rounding <= self::IMPORT_ROUNDING_TOLERANCE_CENTS
            ? $ruleDiscounts
            : [new AppliedDiscount($label, $gap)];
    }

    /**
     * @param list<AppliedDiscount> $existing
     * @param list<AppliedDiscount> $ruleDiscounts
     *
     * @return list<array{label: string, amount: int, ruleId: ?string, manual?: array{kind: string, value: int}, covers?: list<array{productId: string, variant: ?string, quantity: int}>}>
     */
    public static function withGap(array $existing, Money $gap, array $ruleDiscounts, string $label): array
    {
        $explaining = self::explaining($gap, $ruleDiscounts, $label);

        return null === $explaining[0]->ruleId
            ? self::withLabelled($existing, $label, $gap)
            : self::stored([...$existing, ...$explaining]);
    }
}
