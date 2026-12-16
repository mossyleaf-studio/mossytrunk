<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ExternalLine;
use App\Domain\Product\SellableItem;

final readonly class ExternalItemCreator
{
    public function __construct(private ExternalItemVariantResolver $variants)
    {
    }

    public function create(ExternalItemResolutionContext $context, string $name, ?string $variant, ExternalLine $line): ?SellableItem
    {
        $product = $context->catalogue->named($name, $line->category) ?? $context->catalogue->namedWithoutType($name);
        if (null === $variant) {
            return null === $product
                ? $this->variants->sold($context, $context->catalogue->createFor($name, $line->category, $line->unitPrice), null, $line)
                : null;
        }

        $product ??= $context->catalogue->createFor($name, $line->category, $line->unitPrice);
        $product->addVariant($variant);

        return $this->variants->sold($context, $product, $variant, $line);
    }
}
