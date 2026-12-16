<?php

declare(strict_types=1);

namespace App\Design\Application;

final readonly class ProductDesign
{
    public function __construct(
        public string $id,
        public string $name,
        public ?CollectionLabel $collection,
    ) {
    }
}
