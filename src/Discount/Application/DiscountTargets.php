<?php

declare(strict_types=1);

namespace App\Discount\Application;

use App\Design\Domain\DesignCollection;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\TargetNames;
use App\Discount\Domain\TargetSpec;
use App\Product\Domain\Exception\UnknownTypeVariant;
use App\Product\Domain\Exception\UnknownVariant;
use App\Product\Domain\Product;
use App\Product\Domain\ProductType;
use App\Shared\Domain\VariantLabel;

final class DiscountTargets
{
    public static function product(Product $product, ?string $variant = null): TargetSpec
    {
        return TargetSpec::product(
            $product->id(),
            $product->displayName(),
            null === $variant ? null : ($product->variantNamed($variant) ?? throw new UnknownVariant($product->displayName(), $variant)),
        );
    }

    public static function type(ProductType $type, ?string $variant = null, ?DesignCollection $collection = null): TargetSpec
    {
        return TargetSpec::type(
            $type->id(),
            $type->name(),
            null === $variant ? null : (VariantLabel::find($type->variants(), $variant) ?? throw new UnknownTypeVariant($type->name(), $variant)),
            $collection?->id(),
            $collection?->name(),
        );
    }

    public static function on(int $quantity, Product|ProductType $target, ?string $variant = null): ConditionSpec
    {
        return new ConditionSpec($quantity, [$target instanceof Product ? self::product($target, $variant) : self::type($target, $variant)]);
    }

    public static function names(Product|ProductType|DesignCollection ...$subjects): TargetNames
    {
        $names = [];
        foreach ($subjects as $subject) {
            $names[(string) $subject->id()] = $subject instanceof Product ? $subject->displayName() : $subject->name();
        }

        return new TargetNames($names);
    }
}
