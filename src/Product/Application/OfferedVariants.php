<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Shared\Domain\VariantLabel;

final readonly class OfferedVariants
{
    public function add(Product $product, string $variant): string
    {
        $category = $product->category();
        $added = match (true) {
            !VariantLabel::isCombination($variant) => $category->offerVariant($variant),
            null !== VariantLabel::find($category->variants(), VariantLabel::split($variant, [])[0] ?? '') => VariantLabel::sold($variant, $category->variants()),
            default => VariantLabel::plain($variant),
        };
        $product->addVariant($added);

        return $added;
    }

    public function carry(Category $from, Product $target, string $variant): void
    {
        $category = $target->category();
        $isFormat = null !== VariantLabel::find($from->variants(), $variant);
        $target->addVariant($isFormat ? $category->offerVariant($variant) : VariantLabel::sold($variant, $category->variants()));
    }

    public function classify(Product $product, Category $category): void
    {
        foreach (VariantLabel::formatsOf($product->variants(), $product->category()->variants()) as $format) {
            $category->offerVariant($format);
        }
        $product->classify($category);
    }
}
