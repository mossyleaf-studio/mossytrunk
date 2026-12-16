<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ExternalLine;
use App\Domain\Integration\ServiceConnection;
use App\Domain\Integration\UnknownItems;
use App\Domain\Order\OrderedItem;
use App\Domain\Shared\OptionalText;
use App\Domain\Shared\SellableItem;

final readonly class ExternalItemResolver
{
    public function __construct(
        private ExternalItemResolutionContext $context,
        private ExternalItemMemory $memory,
        private ExternalItemMatcher $matcher,
        private ExternalItemCreator $creator,
        private ExternalItemLinkLookup $links,
        private ServiceConnection $connection,
        private string $unknownProduct,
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
        $context = $this->context->at($soldAt);
        $linked = $this->links->resolve($context, $remembered, $line);
        if (null !== $remembered && null !== $linked) {
            $this->memory->seenAgain($remembered, $name);

            return $linked;
        }
        $remembered?->unlink();

        $item = $this->matcher->match($context, $name, $variant, $line);
        if (UnknownItems::CreateProduct === $this->connection->unknownItems()) {
            $item ??= $this->creator->create($context, $name, $variant, $line);
        }
        $seen = $this->memory->remember($remembered, $name, $variant, $line);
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
