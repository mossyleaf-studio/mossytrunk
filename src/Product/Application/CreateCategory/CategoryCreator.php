<?php

declare(strict_types=1);

namespace App\Product\Application\CreateCategory;

use App\Product\Application\CategoryAvailability;
use App\Product\Domain\Category;
use App\Product\Domain\CategoryCode;
use App\Product\Domain\CategoryCodeGenerator;
use App\Product\Domain\CategoryRepository;
use App\Shared\Application\WorkspaceContext;

final readonly class CategoryCreator
{
    public function __construct(
        private CategoryRepository $categories,
        private CategoryAvailability $availability,
        private CategoryCodeGenerator $codes,
        private WorkspaceContext $workspace,
    ) {
    }

    /**
     * @param list<string>       $variants
     * @param array<string, int> $usualPrices
     */
    public function create(string $name, ?string $color = null, ?string $code = null, array $variants = [], bool $prefixesNames = true, array $usualPrices = []): Category
    {
        $this->availability->assertNameFree($name);

        $category = Category::create(
            $this->workspace->current(),
            $name,
            $this->codeOf($name, $code),
            $color ?? Category::paletteColor(\count($this->categories->all())),
        );
        $category->defineVariants($variants);
        $category->priceUsually($usualPrices);
        $category->prefixNames($prefixesNames);
        $this->categories->add($category);

        return $category;
    }

    private function codeOf(string $name, ?string $code): string
    {
        $code = trim($code ?? '');
        if ('' === $code) {
            return $this->codes->generate($name);
        }
        $code = CategoryCode::of($code)->value();
        $this->availability->assertCodeFree($code);

        return $code;
    }
}
