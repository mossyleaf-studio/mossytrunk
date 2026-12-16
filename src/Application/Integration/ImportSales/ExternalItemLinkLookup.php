<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ExternalLine;
use App\Domain\Integration\ExternalItem;
use App\Domain\Order\OrderedItem;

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
        if ($remembered->isSingle()) {
            $component = $remembered->components()[0];
            $product = $context->catalogue->index->withId($component->productId());
            $item = null === $product ? null : $this->variants->sold($context, $product, $component->variant(), $line);

            return null === $item ? null : [new OrderedItem($item, $line->quantity)];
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
}
