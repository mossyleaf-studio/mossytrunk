<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalLine;
use App\Integration\Domain\ExternalItem;
use App\Integration\Domain\ExternalItemComponent;
use App\Order\Domain\OrderedItem;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\SellableItem;

final readonly class ExternalItemLinkLookup
{
    public function __construct(private ExternalItemVariantResolver $variants)
    {
    }

    /**
     * @return list<OrderedItem>|null
     */
    public function resolve(ExternalItemResolutionContext $context, ?ExternalItem $remembered, ExternalLine $line): ?array
    {
        if (null === $remembered || !$remembered->isLinked()) {
            return null;
        }
        if ($remembered->isOutsideCatalogue()) {
            return [$this->outsideCatalogue($line)];
        }
        if ($remembered->isSingle()) {
            return $this->single($context, $remembered->components()[0], $line);
        }

        $items = [];
        foreach ($remembered->components() as $component) {
            $product = $context->catalogue->index->withId($component->productId());
            $item = null === $product ? null : $this->variants->listed($context, $product, $component->variant(), $context->soldAt);
            if (null === $item) {
                return null;
            }
            $items[] = new OrderedItem($item, $component->quantity() * $line->quantity);
        }

        return $items;
    }

    private function outsideCatalogue(ExternalLine $line): OrderedItem
    {
        $variant = OptionalText::of($line->variant);
        $item = SellableItem::outsideCatalogue($this->cut(trim($line->name)), null === $variant ? null : $this->cut($variant), $line->unitPrice);

        return new OrderedItem($item, $line->quantity);
    }

    /**
     * @return list<OrderedItem>|null
     */
    private function single(ExternalItemResolutionContext $context, ExternalItemComponent $component, ExternalLine $line): ?array
    {
        $product = $context->catalogue->index->withId($component->productId());
        $item = null === $product ? null : $this->variants->sold($context, $product, $component->variant(), $line);

        return null === $item ? null : [new OrderedItem($item, $line->quantity)];
    }

    private function cut(string $text): string
    {
        return mb_substr($text, 0, ExternalItem::TEXT_MAX_LENGTH);
    }
}
