<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Shared\Domain\Money;

final readonly class CommissionItem
{
    public function __construct(
        public string $name,
        public int $quantity,
        public Money $unitPrice,
        public ?string $details = null,
    ) {
    }
}
