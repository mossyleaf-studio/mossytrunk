<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\ItemKey;
use Symfony\Component\Uid\Ulid;

final readonly class Movement
{
    public function __construct(
        public Ulid $moment,
        public Ulid $countedSince,
        public int $units,
        public ?ItemKey $item = null,
        public ?Ulid $eventId = null,
    ) {
    }
}
