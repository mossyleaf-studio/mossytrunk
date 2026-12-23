<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Design\Application\CategoryDesigns;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class RenameCategoryVariantHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private ProductRepository $products,
        private CategoryDesigns $designs,
        private DiscountTargetUpkeep $discountTargets,
        private VariantRelabelling $relabelling,
        private RenameProductsVariant $renameDesigned,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $categoryId, string $from, string $to): void
    {
        $category = $this->categories->get(Ulid::fromString($categoryId));
        $current = $category->renameVariant($from, $to);
        $to = VariantLabel::clean($to);

        $products = $this->products->ofCategory($category);
        $productIds = array_map(static fn (Product $product): Ulid => $product->id(), $products);
        foreach ($products as $product) {
            $product->renameVariant($current, $to);
        }
        $this->discountTargets->variantRenamed($category, $productIds, $current, $to);
        ($this->renameDesigned)($this->designs->variantRenamed($category, $current, $to), $current, $to);

        $this->relabelling->relabel($productIds, $current, $to);
        $this->transaction->saveChanges();
    }
}
