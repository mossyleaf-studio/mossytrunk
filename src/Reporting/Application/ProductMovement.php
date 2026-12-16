<?php

declare(strict_types=1);

namespace App\Reporting\Application;

final readonly class ProductMovement
{
    public function __construct(
        public string $date,
        public string $kind,
        public ?string $variant,
        public int $quantity,
        public int $cost,
        public ?string $link,
        public ?string $label,
    ) {
    }
}
