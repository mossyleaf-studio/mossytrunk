<?php

declare(strict_types=1);

namespace App\Integration\Domain;

use App\Shared\Domain\ItemKey;

final readonly class LinkedComponent
{
    public function __construct(
        public ItemKey $item,
        public int $quantity,
        public string $label,
    ) {
    }
}
