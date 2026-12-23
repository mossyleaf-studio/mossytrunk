<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Application\CreateCategory\MiscellaneousCategory;
use App\Product\Domain\Category;
use App\Product\Domain\CategoryRepository;
use Symfony\Component\Uid\Ulid;

final readonly class CategoryChoice
{
    public function __construct(
        private CategoryRepository $categories,
        private MiscellaneousCategory $miscellaneous,
    ) {
    }

    public function of(?string $categoryId): Category
    {
        return null === $categoryId || '' === $categoryId ? $this->miscellaneous->get() : $this->categories->get(Ulid::fromString($categoryId));
    }
}
