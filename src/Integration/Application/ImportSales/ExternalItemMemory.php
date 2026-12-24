<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalLine;
use App\Integration\Domain\ExternalItem;
use App\Integration\Domain\ExternalItemRepository;
use App\Integration\Domain\ServiceConnection;

final class ExternalItemMemory
{
    /** @var array<string, ExternalItem> */
    private array $remembered = [];

    private int $linksDropped;

    public function __construct(private readonly ExternalItemRepository $items, private readonly ServiceConnection $connection, private readonly \DateTimeImmutable $now, ImportTally $kept = new ImportTally())
    {
        $this->linksDropped = $kept->linksDropped;
        foreach ($this->items->ofService($this->connection->service()) as $item) {
            $this->remembered[$item->itemKey()] = $item;
        }
    }

    public function find(string $externalRef, ?string $variant): ?ExternalItem
    {
        return $this->remembered[ExternalItem::keyOf($externalRef, $variant)] ?? null;
    }

    public function remember(?ExternalItem $remembered, string $name, ?string $variant, ExternalLine $line): ExternalItem
    {
        if (null !== $remembered) {
            $this->seenAgain($remembered, $name);

            return $remembered;
        }

        $item = ExternalItem::seen($this->connection->workspace(), $this->connection->service(), ExternalItem::keyOf($line->externalRef, $variant), $this->cut($line->externalRef), $this->cut($name), null === $variant ? null : $this->cut($variant), $this->now);
        $this->items->add($item);
        $this->remembered[$item->itemKey()] = $item;

        return $item;
    }

    public function seenAgain(ExternalItem $item, string $name): void
    {
        $item->seenAgain($this->cut($name), $this->now);
    }

    private function cut(string $text): string
    {
        return mb_substr($text, 0, ExternalItem::TEXT_MAX_LENGTH);
    }

    public function unlink(?ExternalItem $item): void
    {
        if (null === $item) {
            return;
        }
        if ($item->isLinked()) {
            ++$this->linksDropped;
        }
        $item->unlink();
    }

    public function linksDropped(): int
    {
        return $this->linksDropped;
    }

    public function itemsToLink(): int
    {
        return \count(array_filter($this->remembered, static fn (ExternalItem $item): bool => !$item->isLinked()));
    }
}
