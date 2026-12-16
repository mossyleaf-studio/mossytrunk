<?php

declare(strict_types=1);

namespace App\Domain\Integration;

use Symfony\Component\Uid\Ulid;

final readonly class LinkedComponent
{
    public function __construct(
        public Ulid $productId,
        public ?string $variantLabel,
        public int $quantity,
        public string $label,
    ) {
    }
}
