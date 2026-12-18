<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\ItemKey;
use Symfony\Component\Uid\Ulid;

final readonly class ItemMove
{
    public function __construct(
        public ItemKey $from,
        public Ulid $at,
    ) {
    }
}
