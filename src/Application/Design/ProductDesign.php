<?php

declare(strict_types=1);

namespace App\Application\Design;

final readonly class ProductDesign
{
    public function __construct(
        public string $id,
        public string $name,
        public ?CollectionLabel $collection,
    ) {
    }
}
