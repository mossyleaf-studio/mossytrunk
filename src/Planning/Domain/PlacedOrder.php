<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use Symfony\Component\Uid\Ulid;

final readonly class PlacedOrder
{
    public function __construct(
        public Ulid $id,
        public Ulid $supplierId,
        public \DateTimeImmutable $orderedOn,
    ) {
    }
}
