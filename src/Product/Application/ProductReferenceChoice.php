<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Category;

final readonly class ProductReferenceChoice
{
    public function __construct(
        private ProductReferenceGenerator $references,
        private ReferenceAvailability $availability,
    ) {
    }

    public function of(?string $reference, Category $category, string $name): string
    {
        if (null === $reference || '' === trim($reference)) {
            return $this->references->generate($category, $name);
        }

        $this->availability->assertAvailable($reference);

        return $reference;
    }
}
