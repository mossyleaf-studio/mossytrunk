<?php

declare(strict_types=1);

namespace App\Design\Application\CreateFormat;

final readonly class CreateFormat
{
    /**
     * @param list<string> $adaptations
     */
    public function __construct(
        public string $name,
        public ?string $categoryId,
        public int $sellingPriceCents,
        public array $adaptations = [],
    ) {
    }
}
