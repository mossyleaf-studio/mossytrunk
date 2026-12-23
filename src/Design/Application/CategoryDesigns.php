<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\DesignRepository;
use App\Design\Domain\Format;
use App\Design\Domain\FormatRepository;
use App\Product\Domain\Category;

final readonly class CategoryDesigns
{
    public function __construct(
        private FormatRepository $formats,
        private DesignRepository $designs,
    ) {
    }

    public function formatCount(Category $category): int
    {
        return \count($this->formats->ofType($category));
    }

    public function variantRenamed(Category $category, string $from, string $to): void
    {
        foreach ($this->formats->ofType($category) as $format) {
            $format->renameVariant($from, $to);
        }
        foreach ($this->designs->usingCategory($category) as $design) {
            $design->renameVariant($category, $from, $to);
        }
    }

    public function usesVariant(Category $category, string $variant): bool
    {
        return array_any($this->formats->ofType($category), static fn (Format $format): bool => $format->usesVariant($variant))
            || array_any($this->designs->usingCategory($category), static fn ($design): bool => $design->usesVariant($category, $variant));
    }
}
