<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\Money;

final class OrderDiscounts
{
    private const int IMPORT_ROUNDING_TOLERANCE_CENTS = 2;

    /**
     * @param list<AppliedDiscount> $discounts
     *
     * @return list<AppliedDiscount>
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

        return $added ? $discounts : [...$discounts, new AppliedDiscount($label, $amount)];
    }

    /**
     * @param list<AppliedDiscount> $ruleDiscounts
     *
     * @return list<AppliedDiscount>
     */
    public static function explaining(Money $gap, array $ruleDiscounts, string $label): array
    {
        $rounding = abs($gap->subtract(AppliedDiscount::total($ruleDiscounts))->amount());

        return !$gap->isNegative() && [] !== $ruleDiscounts && $rounding <= self::IMPORT_ROUNDING_TOLERANCE_CENTS
            ? $ruleDiscounts
            : [new AppliedDiscount($label, $gap)];
    }

    /**
     * @param list<AppliedDiscount> $existing
     * @param list<AppliedDiscount> $ruleDiscounts
     *
     * @return list<AppliedDiscount>
     */
    public static function withGap(array $existing, Money $gap, array $ruleDiscounts, string $label): array
    {
        $explaining = self::explaining($gap, $ruleDiscounts, $label);

        return null === $explaining[0]->ruleId
            ? self::withLabelled($existing, $label, $gap)
            : [...$existing, ...$explaining];
    }
}
