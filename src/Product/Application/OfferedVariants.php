<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Shared\Domain\VariantLabel;

final readonly class OfferedVariants
{
    public function __construct(private CategoryFormats $formats)
    {
    }

    public function add(Product $product, string $variant): string
    {
        $label = VariantLabel::clean($variant);
        $category = $product->category();
        $fitted = FittedVariant::of($label, $category->variants());
        $added = VariantLabel::isCombination($label) ? $fitted : $this->offer($category, $fitted);
        $held = $product->variantNamed($added);
        if (null !== $held) {
            return $held;
        }
        $product->addVariant($added);

        return $added;
    }

    public function carry(Category $from, Product $target, string $variant): void
    {
        $category = $target->category();
        $isFormat = null !== VariantLabel::find($from->variants(), $variant);
        $target->addVariant($isFormat ? $this->offer($category, $variant) : VariantLabel::sold($variant, $category->variants()));
    }

    public function classify(Product $product, Category $category): void
    {
        $this->formats->gaining($category, fn (): array => $category->offerVariants(VariantLabel::formatsOf($product->variants(), $product->category()->variants())));
        $product->classify($category);
    }

    private function offer(Category $category, string $variant): string
    {
        return $this->formats->gaining($category, fn (): string => $category->offerVariant($variant));
    }
}
