<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantSide;
use Symfony\Component\Uid\Ulid;

final readonly class RenameProductsVariant
{
    public function __construct(
        private ProductRepository $products,
        private DiscountTargetUpkeep $discountTargets,
        private VariantRelabelling $relabelling,
    ) {
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function __invoke(array $productIds, string $from, string $to): void
    {
        $categories = [];
        $renamed = [];
        foreach ($this->products->getMany($productIds) as $product) {
            $product->renameVariant($from, $to, VariantSide::Option);
            $categories[(string) $product->category()->id()] = $product->category();
            $renamed[(string) $product->category()->id()][] = $product->id();
        }
        foreach ($categories as $id => $category) {
            $formats = $category->variants();
            if (!$this->heldElsewhere($category, $productIds, $from)) {
                $this->discountTargets->variantRenamed($category, [], $from, $to, VariantSide::Option, $formats);
            }
            $this->discountTargets->variantRenamed(null, $renamed[$id], $from, $to, VariantSide::Option, $formats);
            if (null === VariantLabel::find($formats, $from)) {
                $this->relabelling->relabel($renamed[$id], $from, $to, VariantSide::Option);
            } else {
                $this->relabelling->relabelCombinedOption($renamed[$id], $from, $to);
            }
        }
    }

    /**
     * @param list<Ulid> $productIds
     */
    private function heldElsewhere(Category $category, array $productIds, string $variant): bool
    {
        return array_any($this->products->ofCategory($category), static fn (Product $product): bool => !array_any($productIds, static fn (Ulid $id): bool => $id->equals($product->id()))
            && array_any($product->variants(), static fn (string $label): bool => VariantLabel::hasOption($label, $variant, $category->variants())));
    }
}
