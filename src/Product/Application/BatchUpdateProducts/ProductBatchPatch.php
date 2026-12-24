<?php

declare(strict_types=1);

namespace App\Product\Application\BatchUpdateProducts;

use App\Product\Application\OfferedVariants;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Product\Domain\VariantCombinations;
use App\Product\Domain\VariantLengths;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;

final readonly class ProductBatchPatch
{
    public function __construct(
        private BatchUpdateProducts $command,
        private ?Category $category,
        private SellingRepricing $selling,
        private ?ChannelRepricing $repricing,
        private OfferedVariants $offered,
        private \DateTimeImmutable $now,
    ) {
    }

    public function applyTo(Product $product): void
    {
        $this->reprice($product);
        if (null !== $this->category) {
            $this->offered->classify($product, $this->category);
        }
        $this->changeVariants($product);
        $product->assertVariantChosen();
        $product->prices()->byFormat()->align([], $this->now);
    }

    private function reprice(Product $product): void
    {
        $formats = $product->prices()->formats();
        $format = $this->command->priceFormat ?? '';
        $concerned = '' === $format ? [] === $formats : null !== VariantLabel::find($formats, $format);
        if (!$concerned) {
            return;
        }
        if (null !== $this->command->sellingPriceCents) {
            $this->selling->reprice($product, Money::cents($this->command->sellingPriceCents), $format);
        }
        $this->repricing?->applyTo($product, $format);
    }

    private function changeVariants(Product $product): void
    {
        VariantLengths::assertFit($this->command->addVariants, [...$product->category()->variants(), ...$product->variants()]);
        $combinations = VariantCombinations::of($product->variants(), $product->category()->variants());
        foreach ($this->command->removeVariants as $variant) {
            $combinations = $combinations->removing(trim($variant));
        }
        foreach ($this->command->addVariants as $variant) {
            $combinations = $combinations->adding($variant);
        }
        VariantLengths::assertStorable($combinations->labels());
        if ($combinations->labels() !== $product->variants()) {
            $product->replaceVariants($combinations->labels());
        }
    }
}
