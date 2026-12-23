<?php

declare(strict_types=1);

namespace App\Design\Application;

final readonly class ProductDesign
{
    /**
     * @param list<string> $variants
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?CollectionLabel $collection,
        public array $variants,
        public ?string $formatId,
    ) {
    }
}
