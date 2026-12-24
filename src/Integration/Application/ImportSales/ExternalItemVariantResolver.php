<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalLine;
use App\Integration\Application\LinePrices;
use App\Product\Application\FittedVariant;
use App\Product\Domain\Exception\InvalidProduct;
use App\Product\Domain\Product;
use App\Shared\Domain\SellableItem;
use Psr\Clock\ClockInterface;

final readonly class ExternalItemVariantResolver
{
    public function __construct(private ClockInterface $clock)
    {
    }

    public function matchWithVariant(ExternalItemResolutionContext $context, ?Product $product, string $name, string $variant, ExternalLine $line): ?SellableItem
    {
        $known = null === $product ? null : self::held($product, $variant);
        if (null !== $product && null !== $known) {
            return $this->sold($context, $product, $known, $line);
        }

        foreach ([\sprintf('%s %s', $name, $variant), \sprintf('%s - %s', $name, $variant), \sprintf('%s (%s)', $name, $variant)] as $splitName) {
            $split = $context->catalogue->index->named($splitName, $line->category);
            if (null !== $split && !$split->hasVariants()) {
                return $this->sold($context, $split, null, $line);
            }
        }

        if (null !== $product && !$product->hasVariants() && !$context->catalogue->growth->wasCreated($product)) {
            return $this->sold($context, $product, null, $line);
        }

        return null;
    }

    public function withoutVariant(ExternalItemResolutionContext $context, Product $product, ExternalLine $line): ?SellableItem
    {
        if (!$product->hasVariants()) {
            return $this->sold($context, $product, null, $line);
        }
        $variants = $product->variants();

        return 1 === \count($variants) ? $this->sold($context, $product, $variants[0], $line) : null;
    }

    public function forProduct(ExternalItemResolutionContext $context, Product $product, ?string $variant, ExternalLine $line): ?SellableItem
    {
        if (null === $variant) {
            return $this->withoutVariant($context, $product, $line);
        }
        if (!$product->hasVariants()) {
            return $this->sold($context, $product, null, $line);
        }
        $known = self::held($product, $variant);

        return null === $known ? null : $this->sold($context, $product, $known, $line);
    }

    public function sold(ExternalItemResolutionContext $context, Product $product, ?string $variant, ExternalLine $line): ?SellableItem
    {
        $created = $context->catalogue->growth->wasCreated($product);
        $prices = $product->prices();
        $priceable = [] === $prices->formats() || '' !== $prices->formatOf($variant);
        if ($created && $priceable && $line->unitPrice->greaterThan($prices->current($variant))) {
            $prices->reprice($line->unitPrice, $this->clock->now(), $variant);
        }

        $item = $this->listed($context, $product, $variant, $created ? null : $context->soldAt);
        if (null === $item) {
            return null;
        }

        if (LinePrices::Listed === $context->linePrices) {
            return $item->at($line->unitPrice);
        }

        return $line->unitPrice->greaterThan($item->sellingPrice) ? $item->at($line->unitPrice) : $item;
    }

    public function listed(ExternalItemResolutionContext $context, Product $product, ?string $variant, ?\DateTimeImmutable $soldAt): ?SellableItem
    {
        try {
            return $product->prices()->sellableOn($context->channelId, $variant, $soldAt);
        } catch (InvalidProduct) {
            return null;
        }
    }

    private static function held(Product $product, string $variant): ?string
    {
        return $product->variantNamed($variant) ?? $product->variantNamed(FittedVariant::of($variant, $product->category()->variants()));
    }
}
