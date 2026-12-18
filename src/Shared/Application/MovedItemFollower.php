<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Domain\ItemKey;
use App\Shared\Domain\SellableItem;

interface MovedItemFollower
{
    public function followMove(ItemKey $from, SellableItem $to): void;
}
