<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Design;
use App\Product\Domain\Product;
use App\Shared\Domain\VariantLabel;
use Psr\Clock\ClockInterface;

final readonly class ProductAdoption
{
    public function __construct(private ClockInterface $clock)
    {
    }

    /**
     * @return list<string>
     */
    public function adopt(Design $design, Product $product): array
    {
        $category = $product->category();
        $prices = [];
        foreach (VariantLabel::formatsOf($product->variants(), $category->variants()) ?: [''] as $format) {
            $prices[$format] = $product->prices()->current($format)->amount();
        }
        $design->adopt($category, $product->id(), $product->name(), $prices, $this->clock->now());

        $options = array_map(static fn (string $label): ?string => VariantLabel::split($label, $category->variants())[1], $product->variants());
        $before = $design->variants()->labels();
        $design->declareVariants($design->variants()->joinedBy(array_values(array_filter($options, is_string(...)))));
        foreach ($design->variants()->archivedLabels() as $archived) {
            $product->archiveVariant($archived, true);
        }

        return array_values(array_diff($design->variants()->labels(), $before));
    }
}
