<?php

declare(strict_types=1);

namespace App\Stock\Presentation\Api;

use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class StockCheckPayload
{
    /**
     * @param list<CountedItemPayload> $items
     */
    public function __construct(
        #[Assert\Count(min: 1, minMessage: 'stockCheck.items.atLeastOne')]
        #[Assert\Valid]
        public array $items = [],
    ) {
    }

    public function toCommand(string $eventId): TakeStockCheck
    {
        return new TakeStockCheck($eventId, array_map(static fn (CountedItemPayload $item): CountedItem => $item->toCountedItem(), $this->items));
    }
}
