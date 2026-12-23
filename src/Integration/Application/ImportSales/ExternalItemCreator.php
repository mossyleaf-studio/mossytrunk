<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalLine;
use App\Product\Application\OfferedVariants;
use App\Shared\Domain\SellableItem;

final readonly class ExternalItemCreator
{
    public function __construct(private ExternalItemVariantResolver $variants, private OfferedVariants $offered)
    {
    }

    public function create(ExternalItemResolutionContext $context, string $name, ?string $variant, ExternalLine $line): ?SellableItem
    {
        $product = $context->catalogue->index->find($name, $line->category);
        if (null === $variant) {
            return null === $product
                ? $this->variants->sold($context, $context->catalogue->growth->createFor($name, $line->category, $line->unitPrice), null, $line)
                : null;
        }

        $product ??= $context->catalogue->growth->createFor($name, $line->category, $line->unitPrice);
        $added = $this->offered->add($product, $variant);

        return $this->variants->sold($context, $product, $added, $line);
    }
}
