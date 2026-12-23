<?php

declare(strict_types=1);

namespace App\Product\Application\ListCategories;

use App\Product\Domain\Category;

final readonly class CategoryView
{
    /**
     * @param list<string>       $variants
     * @param list<string>       $archivedVariants
     * @param array<string, int> $usualPrices
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $code,
        public string $color,
        public array $variants,
        public bool $prefixesNames,
        public array $archivedVariants,
        public bool $archived,
        public array $usualPrices,
    ) {
    }

    public static function fromCategory(Category $category): self
    {
        return new self((string) $category->id(), $category->name(), $category->code(), $category->color(), $category->variants(), $category->prefixesNames(), $category->archivedVariants(), $category->isArchived(), $category->usualPrices());
    }
}
