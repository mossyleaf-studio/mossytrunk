<?php

declare(strict_types=1);

namespace App\Design\Application\AdjustRendition;

final readonly class AdjustRendition
{
    /**
     * @param list<string> $variants
     */
    public function __construct(
        public string $designId,
        public string $renditionId,
        public string $productName,
        public int $sellingPriceCents,
        public array $variants = [],
    ) {
    }
}
