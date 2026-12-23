<?php

declare(strict_types=1);

namespace App\Product\Application\CreateCategory;

use App\Product\Domain\Category;
use App\Product\Domain\CategoryRepository;
use App\Shared\Application\Translator;

final readonly class MiscellaneousCategory
{
    public function __construct(
        private CategoryRepository $categories,
        private CategoryCreator $creator,
        private Translator $translator,
    ) {
    }

    public function get(): Category
    {
        $name = $this->translator->trans('category.miscellaneous');

        return $this->categories->findByName($name) ?? $this->creator->create($name, prefixesNames: false);
    }
}
