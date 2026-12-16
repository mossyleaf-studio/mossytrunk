<?php

declare(strict_types=1);

namespace App\Application\Product;

use App\Domain\Product\ProductType;

final readonly class ProductReferenceChoice
{
    public function __construct(
        private ProductReferenceGenerator $references,
        private ReferenceAvailability $availability,
    ) {
    }

    public function of(?string $reference, ProductType $type, string $name): string
    {
        if (null === $reference || '' === trim($reference)) {
            return $this->references->generate($type, $name);
        }

        $this->availability->assertAvailable($reference);

        return $reference;
    }
}
