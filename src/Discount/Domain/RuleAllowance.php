<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Discount\Domain\Exception\TooManyDiscountRules;
use App\Discount\Domain\Exception\TooManyDiscountTargets;

final class RuleAllowance
{
    public const int TARGETS = 50;
    public const int RULES = 200;

    public static function assertRoomBeside(int $heldRules): void
    {
        if ($heldRules >= self::RULES) {
            throw new TooManyDiscountRules(self::RULES);
        }
    }

    /**
     * @param list<ConditionSpec> $conditions
     */
    public static function assertTargetsFit(array $conditions): void
    {
        if (array_sum(array_map(static fn (ConditionSpec $condition): int => \count($condition->targets), $conditions)) > self::TARGETS) {
            throw new TooManyDiscountTargets(self::TARGETS);
        }
    }
}
