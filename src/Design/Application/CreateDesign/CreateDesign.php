<?php

declare(strict_types=1);

namespace App\Design\Application\CreateDesign;

final readonly class CreateDesign
{
    /**
     * @param list<string> $categoryIds
     * @param list<string> $variants
     */
    public function __construct(
        public string $name,
        public ?string $collectionId = null,
        public ?string $notes = null,
        public array $categoryIds = [],
        public array $variants = [],
    ) {
    }
}
