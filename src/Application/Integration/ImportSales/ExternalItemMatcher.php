<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ExternalLine;
use App\Domain\Product\SellableItem;

final readonly class ExternalItemMatcher
{
    public function __construct(private ExternalItemVariantResolver $variants)
    {
    }

    public function match(ExternalItemResolutionContext $context, string $name, ?string $variant, ExternalLine $line): ?SellableItem
    {
        $bySku = null === $line->sku ? null : $this->bySku($context, $line->sku, $variant, $line);
        if (null !== $bySku) {
            return $bySku;
        }

        $product = $context->catalogue->named($name, $line->category) ?? $context->catalogue->namedWithoutType($name);
        if (null !== $variant) {
            return $this->variants->matchWithVariant($context, $product, $name, $variant, $line);
        }
        if (null !== $product) {
            return $this->variants->withoutVariant($context, $product, $line);
        }

        foreach (self::splitVariant($name) as [$productName, $candidate]) {
            $named = $context->catalogue->named($productName, $line->category);
            $known = $named?->variantNamed($candidate);
            if (null !== $named && null !== $known) {
                return $this->variants->sold($context, $named, $known, $line);
            }
        }

        return null;
    }

    private function bySku(ExternalItemResolutionContext $context, string $sku, ?string $variant, ExternalLine $line): ?SellableItem
    {
        $byReference = $context->catalogue->withReference($sku);
        if (null !== $byReference) {
            return $this->variants->forProduct($context, $byReference, $variant, $line);
        }

        $byVariant = $context->catalogue->withVariantSku($sku);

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
