<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Design;
use App\Design\Domain\DesignRepository;
use App\Product\Domain\Category;

final readonly class CategoryDesigns
{
    public function __construct(private DesignRepository $designs)
    {
    }

    public function count(Category $category): int
    {
        return \count($this->designs->usingCategory($category));
    }

    public function variantRenamed(Category $category, string $from, string $to): void
    {
        foreach ($this->designs->usingCategory($category) as $design) {
            $design->renameVariant($category, $from, $to);
        }
    }

    public function usesVariant(Category $category, string $variant): bool
    {
        return array_any($this->designs->usingCategory($category), static fn (Design $design): bool => $design->usesVariant($category, $variant));
    }
}
