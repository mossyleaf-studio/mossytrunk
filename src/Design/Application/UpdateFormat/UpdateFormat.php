<?php

declare(strict_types=1);

namespace App\Design\Application\UpdateFormat;

final readonly class UpdateFormat
{
    /**
     * @param list<string> $adaptations
     */
    public function __construct(
        public string $formatId,
        public string $name,
        public ?string $categoryId,
        public int $sellingPriceCents,
        public array $adaptations = [],
    ) {
    }
}
