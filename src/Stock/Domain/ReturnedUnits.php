<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use Symfony\Component\Uid\Ulid;

final readonly class ReturnedUnits
{
    public function __construct(
        public Ulid $receivedWith,
        public int $quantity,
    ) {
    }
}
