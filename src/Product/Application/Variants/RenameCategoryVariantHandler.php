<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Design\Application\CategoryDesigns;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Application\CategoryFormats;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantSide;
use Symfony\Component\Uid\Ulid;

final readonly class RenameCategoryVariantHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private ProductRepository $products,
        private CategoryDesigns $designs,
        private CategoryFormats $formats,
        private DiscountTargetUpkeep $discountTargets,
        private VariantRelabelling $relabelling,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $categoryId, string $from, string $to): void
    {
        $category = $this->categories->get(Ulid::fromString($categoryId));
        $products = $this->products->ofCategory($category);
        $productIds = array_map(static fn (Product $product): Ulid => $product->id(), $products);
        $current = $this->formats->gaining($category, static function () use ($category, $products, $from, $to): string {
            $current = $category->renameVariant($from, $to);
            $to = VariantLabel::clean($to);
            foreach ($products as $product) {
                $product->renameVariant($current, $to, VariantSide::Format);
                $product->prices()->byFormat()->rename($current, $to);
            }

            return $current;
        });
        $to = VariantLabel::clean($to);
        $this->designs->variantRenamed($category, $current, $to);
        $this->discountTargets->variantRenamed($category, $productIds, $current, $to, VariantSide::Format);

        $this->relabelling->relabel($productIds, $current, $to, VariantSide::Format, false);
        $this->transaction->saveChanges();
    }
}
