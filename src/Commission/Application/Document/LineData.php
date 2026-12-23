<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

use App\Shared\Domain\Money;

final readonly class LineData
{
    public function __construct(
        public string $name,
        public ?string $details,
        public int $quantity,
        public Money $unitPrice,
        public Money $total,
    ) {
    }
}
