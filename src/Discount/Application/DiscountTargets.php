<?php

declare(strict_types=1);

namespace App\Discount\Application;

use App\Design\Domain\DesignCollection;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\TargetNames;
use App\Discount\Domain\TargetSpec;
use App\Product\Domain\Category;
use App\Product\Domain\Exception\UnknownCategoryVariant;
use App\Product\Domain\Exception\UnknownVariant;
use App\Product\Domain\Product;
use App\Shared\Domain\VariantLabel;

final class DiscountTargets
{
    public static function product(Product $product, ?string $variant = null): TargetSpec
    {
        return TargetSpec::product(
            $product->id(),
            $product->displayName(),
            null === $variant ? null : (VariantLabel::held($product->variants(), $variant) ?? throw new UnknownVariant($product->displayName(), $variant)),
        );
    }

    public static function category(Category $category, ?string $variant = null, ?DesignCollection $collection = null): TargetSpec
    {
        return TargetSpec::category(
            $category->id(),
            $category->name(),
            null === $variant ? null : self::categoryVariant($category, $variant),
            $collection?->id(),
            $collection?->name(),
        );
    }

    private static function categoryVariant(Category $category, string $variant): string
    {
        return VariantLabel::isCombination($variant)
            ? VariantLabel::sold($variant, $category->variants())
            : VariantLabel::find($category->variants(), $variant) ?? throw new UnknownCategoryVariant($category->name(), $variant);
    }

    public static function on(int $quantity, Product|Category $target, ?string $variant = null): ConditionSpec
    {
        return new ConditionSpec($quantity, [$target instanceof Product ? self::product($target, $variant) : self::category($target, $variant)]);
    }

    public static function names(Product|Category|DesignCollection ...$subjects): TargetNames
    {
        $names = [];
        foreach ($subjects as $subject) {
            $names[(string) $subject->id()] = $subject instanceof Product ? $subject->displayName() : $subject->name();
        }

        return new TargetNames($names);
    }
}
