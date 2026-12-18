<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\ItemKey;
use Symfony\Component\Uid\Ulid;

final readonly class Taking
{
    public function __construct(
        public Ulid $takenWith,
        public int $quantity,
        public ?Ulid $countedFrom = null,
        public ?ItemKey $item = null,
    ) {
    }

    public function countedSince(): Ulid
    {
        return $this->countedFrom ?? $this->takenWith;
    }
}
