<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ExternalLine;
use App\Application\Integration\LinePrices;
use App\Domain\Integration\ServiceConnection;
use App\Domain\Integration\UnknownItems;
use App\Domain\Order\OrderedItem;
use App\Domain\Product\SellableItem;
use App\Domain\Sales\SalesChannel;
use App\Domain\Shared\OptionalText;

final readonly class ExternalItemResolver
{
    public function __construct(
        private ImportedCatalogue $catalogue,
        private ExternalItemMemory $memory,
        private ExternalItemMatcher $matcher,
        private ExternalItemCreator $creator,
        private ExternalItemLinkLookup $links,
        private ServiceConnection $connection,
        private LinePrices $linePrices,
        private \DateTimeImmutable $now,
        private string $unknownProduct,
        private ?SalesChannel $channel,
    ) {
    }

    /**
     * @return list<OrderedItem>|null
     */
    public function resolve(ExternalLine $line, ?\DateTimeImmutable $soldAt = null): ?array
    {
        $name = trim($line->name);
        if ('' === $name) {
            return [new OrderedItem(SellableItem::unknown($this->unknownProduct, $line->unitPrice), $line->quantity)];
        }

        $variant = OptionalText::of($line->variant);
        $remembered = $this->memory->find($line->externalRef, $variant);
        $context = new ExternalItemResolutionContext($this->catalogue, $this->linePrices, $this->channel, $soldAt);
        $linked = $this->links->resolve($context, $remembered, $line);
        if (null !== $remembered && null !== $linked) {
            $remembered->seenAgain($name, $this->now);

            return $linked;
        }
        $remembered?->unlink();

        $item = $this->matcher->match($context, $name, $variant, $line);
        if (UnknownItems::CreateProduct === $this->connection->unknownItems()) {
            $item ??= $this->creator->create($context, $name, $variant, $line);
        }
        $seen = $this->memory->remember($remembered, $name, $variant, $line, $this->now);
        if (null === $item?->productId) {
            return null;
        }
        $seen->link($item->productId, $item->variant);

        return [new OrderedItem($item, $line->quantity)];
    }

    public function itemsToLink(): int
    {
        return $this->memory->itemsToLink();
    }
}
