<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;

final readonly class StockItemView
{
    /**
     * @param list<array{id: string, receivedAt: string, origin: string, sourceId: ?string, quantity: int, remaining: int, totalCost: int, unitCost: int}> $lots
     */
    public function __construct(
        public ?string $variant,
        public int $onHand,
        public bool $low,
        public bool $negative,
        public int $remainingValue,
        public array $lots,
    ) {
    }

    public static function of(?string $variant, ?StockItem $item, int $threshold): self
    {
        return new self(
            $variant,
            $item?->onHand() ?? 0,
            null === $item ? 0 <= $threshold : $item->isLowAt($threshold),
            $item?->isNegative() ?? false,
            $item?->remainingValue()->amount() ?? 0,
            array_map(static fn (StockLot $lot): array => [
                'id' => (string) $lot->id(),
                'receivedAt' => $lot->receivedAt()->format(\DateTimeInterface::ATOM),
                'origin' => $lot->origin()->value,
                'sourceId' => null === $lot->sourceId() ? null : (string) $lot->sourceId(),
                'quantity' => $lot->quantity(),
                'remaining' => $lot->remaining(),
                'totalCost' => $lot->totalCost()->amount(),
                'unitCost' => $lot->unitCost()->amount(),
            ], array_reverse($item?->lots() ?? [])),
        );
    }
}
