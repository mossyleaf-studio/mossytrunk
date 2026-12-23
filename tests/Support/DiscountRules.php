<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Discount\Application\ConditionDefinition;
use App\Discount\Application\DiscountRuleDefinition;
use App\Discount\Application\ListDiscountRules\DiscountRuleView;
use App\Discount\Application\TargetDefinition;

final class DiscountRules
{
    public static function fixedPrice(string $name, int $cents, ConditionDefinition ...$conditions): DiscountRuleDefinition
    {
        return new DiscountRuleDefinition($name, array_values($conditions), 'fixedPrice', $cents);
    }

    public static function product(string $productId, int $quantity, ?string $variant = null): ConditionDefinition
    {
        return new ConditionDefinition($quantity, [self::productTarget($productId, $variant)]);
    }

    public static function category(string $categoryId, int $quantity, ?string $variant = null): ConditionDefinition
    {
        return new ConditionDefinition($quantity, [self::categoryTarget($categoryId, $variant)]);
    }

    public static function anyOf(int $quantity, TargetDefinition ...$targets): ConditionDefinition
    {
        return new ConditionDefinition($quantity, array_values($targets));
    }

    public static function productTarget(string $productId, ?string $variant = null): TargetDefinition
    {
        return new TargetDefinition(TargetDefinition::PRODUCT, $productId, $variant);
    }

    public static function categoryTarget(string $categoryId, ?string $variant = null, ?string $collectionId = null): TargetDefinition
    {
        return new TargetDefinition(TargetDefinition::CATEGORY, $categoryId, $variant, $collectionId);
    }

    public static function formatTarget(string $formatId, ?string $collectionId = null): TargetDefinition
    {
        return new TargetDefinition(TargetDefinition::FORMAT, $formatId, null, $collectionId);
    }

    /**
     * @return list<string>
     */
    public static function names(DiscountRuleView $rule): array
    {
        return array_map(static fn (array $condition): string => implode(' / ', array_column($condition['targets'], 'name')), $rule->conditions);
    }
}
