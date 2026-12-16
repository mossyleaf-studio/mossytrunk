<?php

declare(strict_types=1);

namespace App\Domain\Integration;

use App\Domain\Shared\ItemKey;

final readonly class LinkedComponent
{
    public function __construct(
        public ItemKey $item,
        public int $quantity,
        public string $label,
    ) {
    }
}
