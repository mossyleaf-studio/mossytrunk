<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalLine;
use App\Product\Domain\Product;
use App\Shared\Domain\SellableItem;
use Symfony\Component\Uid\Ulid;

final readonly class ExternalItemMatcher
{
    public function __construct(private ExternalItemVariantResolver $variants)
    {
    }

    public function match(ExternalItemResolutionContext $context, string $name, ?string $variant, ExternalLine $line): ?SellableItem
    {
        $identified = $this->identified($context, $line);
        if (null !== $identified) {
            return $this->byId($context, $identified, $variant, $line);
        }

        $bySku = null === $line->sku ? null : $this->bySku($context, $line->sku, $variant, $line);
        if (null !== $bySku) {
            return $bySku;
        }

        $product = $context->catalogue->index->find($name, $line->category);
        if (null !== $variant) {
            return $this->variants->matchWithVariant($context, $product, $name, $variant, $line);
        }
        if (null !== $product) {
            return $this->variants->withoutVariant($context, $product, $line);
        }

        foreach (self::splitVariant($name) as [$productName, $candidate]) {
            $named = $context->catalogue->index->named($productName, $line->category);
            $known = $named?->variantNamed($candidate);
            if (null !== $named && (null !== $known || $named->wasSoldAs($candidate))) {
                return $this->variants->sold($context, $named, $known, $line);
            }
        }

        return null;
    }

    public function identified(ExternalItemResolutionContext $context, ExternalLine $line): ?Product
    {
        if (null === $line->productId || !Ulid::isValid($line->productId)) {
            return null;
        }
        $product = $context->catalogue->index->withId(Ulid::fromString($line->productId));

        return true === $product?->isSupply() ? null : $product;
    }

    private function byId(ExternalItemResolutionContext $context, Product $product, ?string $variant, ExternalLine $line): ?SellableItem
    {
        $byVariantSku = null === $line->sku ? null : $context->catalogue->index->withVariantSku($line->sku);

        return null !== $byVariantSku && $byVariantSku[0] === $product
            ? $this->variants->sold($context, $product, $byVariantSku[1], $line)
            : $this->variants->forProduct($context, $product, $variant, $line);
    }

    private function bySku(ExternalItemResolutionContext $context, string $sku, ?string $variant, ExternalLine $line): ?SellableItem
    {
        $byReference = $context->catalogue->index->withReference($sku);
        if (null !== $byReference) {
            return $this->variants->forProduct($context, $byReference, $variant, $line);
        }

        $byVariant = $context->catalogue->index->withVariantSku($sku);

        return null === $byVariant ? null : $this->variants->sold($context, $byVariant[0], $byVariant[1], $line);
    }

    /**
     * @return list<array{string, string}>
     */
    private static function splitVariant(string $name): array
    {
        $candidates = [];
        if (preg_match('/^(.+?)\s+-\s+(.+)$/u', $name, $matches)) {
            $candidates[] = [trim($matches[1]), trim($matches[2])];
        }
        if (preg_match('/^(.+?)\s*\((.+)\)$/u', $name, $matches)) {
            $candidates[] = [trim($matches[1]), trim($matches[2])];
        }
        $words = preg_split('/\s+/u', $name) ?: [];
        for ($cut = \count($words) - 1; $cut > 0; --$cut) {
            $candidates[] = [implode(' ', \array_slice($words, 0, $cut)), implode(' ', \array_slice($words, $cut))];
        }

        return $candidates;
    }
}
