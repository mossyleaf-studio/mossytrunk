<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ExternalLine;
use App\Domain\Integration\ExternalItem;
use App\Domain\Integration\ExternalItemRepository;
use App\Domain\Integration\ServiceConnection;

final class ExternalItemMemory
{
    /** @var array<string, ExternalItem> */
    private array $remembered = [];

    public function __construct(private readonly ExternalItemRepository $items, private readonly ServiceConnection $connection)
    {
        foreach ($this->items->ofService($this->connection->service()) as $item) {
            $this->remembered[$item->itemKey()] = $item;
        }
    }

    public function find(string $externalRef, ?string $variant): ?ExternalItem
    {
        return $this->remembered[ExternalItem::keyOf($externalRef, $variant)] ?? null;
    }

    public function remember(?ExternalItem $remembered, string $name, ?string $variant, ExternalLine $line, \DateTimeImmutable $now): ExternalItem
    {
        if (null !== $remembered) {
            $remembered->seenAgain($name, $now);

            return $remembered;
        }

        $item = ExternalItem::seen($this->connection->workspace(), $this->connection->service(), $line->externalRef, $name, $variant, $now);
        $this->items->add($item);
        $this->remembered[$item->itemKey()] = $item;

        return $item;
    }

    public function itemsToLink(): int
    {
        return \count(array_filter($this->remembered, static fn (ExternalItem $item): bool => !$item->isLinked()));
    }
}
