<?php

declare(strict_types=1);

namespace App\Product\Application\DeleteCategory;

use App\Design\Application\CategoryDesigns;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\Exception\CategoryStillUsed;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteCategoryHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private ProductRepository $products,
        private CategoryDesigns $designs,
        private DiscountTargetUpkeep $discountTargets,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $categoryId): void
    {
        $category = $this->categories->get(Ulid::fromString($categoryId));

        $products = \count($this->products->ofCategory($category));
        $formats = $this->designs->formatCount($category);
        if ($products > 0 || $formats > 0) {
            throw new CategoryStillUsed($category->name(), $products, $formats);
        }

        $this->discountTargets->categoryRemoved($category);
        $this->categories->remove($category);
        $this->transaction->saveChanges();
    }
}
