<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Shared\Domain\VariantLabel;

final readonly class FirstVariantMove
{
    public function __construct(private VariantRelabelling $relabelling)
    {
    }

    /**
     * @param list<string> $held
     */
    public function __invoke(Product $product, array $held, Category $former, Category $category): void
    {
        if (array_any($held, VariantLabel::isCombination(...))) {
            return;
        }
        $formats = [...$former->variants(), ...$category->variants()];
        foreach ([] === $held ? [null] : $held as $from) {
            $to = array_find($product->variants(), static fn (string $label): bool => null === $from
                ? null !== VariantLabel::split($label, $formats)[1]
                : VariantLabel::isCombination($label) && VariantLabel::contains($label, $from, $formats));
            if (null !== $to && !$product->sells($from)) {
                $this->relabelling->move($product->id(), $from, $to);
            }
        }
    }
}
