<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;

final readonly class ExternalLine
{
    public ?string $variant;

    public function __construct(
        public string $externalRef,
        public string $name,
        public Money $unitPrice,
        public int $quantity,
        ?string $variant = null,
        public ?string $category = null,
        public ?string $sku = null,
        public ?string $productId = null,
    ) {
        $this->variant = OptionalText::of(null === $variant ? null : preg_replace('/\p{Cc}/u', ' ', $variant) ?? $variant);
    }
}
