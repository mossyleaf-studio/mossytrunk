<?php

declare(strict_types=1);

namespace App\Design\Application\AdjustRendition;

final readonly class AdjustRendition
{
    /**
     * @param array<string, int> $formatPrices
     */
    public function __construct(
        public string $designId,
        public string $renditionId,
        public string $productName,
        public array $formatPrices,
    ) {
    }
}
