<?php

declare(strict_types=1);

namespace App\Product\Application\ListCategories;

use App\Product\Domain\CategoryRepository;

final readonly class ListCategoriesHandler
{
    public function __construct(private CategoryRepository $categories)
    {
    }

    /**
     * @return list<CategoryView>
     */
    public function __invoke(): array
    {
        return array_map(CategoryView::fromCategory(...), $this->categories->all());
    }
}
