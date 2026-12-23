<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\DesignRepository;
use App\Design\Domain\FormatRepository;
use App\Product\Domain\Category;
use Symfony\Component\Uid\Ulid;

final readonly class CategoryDesigns
{
    public function __construct(
        private FormatRepository $formats,
        private DesignRepository $designs,
    ) {
    }

    public function formatCount(Category $category): int
    {
        return \count($this->formats->ofCategory($category));
    }

    /**
     * @return list<Ulid>
     */
    public function variantRenamed(Category $category, string $from, string $to): array
    {
        $productIds = [];
        foreach ($this->designs->usingCategory($category) as $design) {
            if (null !== $design->variants()->find($from)) {
                $design->declareVariants($design->variants()->renamed($from, $to));
                $productIds = [...$productIds, ...$design->productIds()];
            }
        }

        return $productIds;
    }
}
