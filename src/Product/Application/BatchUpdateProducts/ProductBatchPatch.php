<?php

declare(strict_types=1);

namespace App\Product\Application\BatchUpdateProducts;

use App\Product\Application\OfferedVariants;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Product\Domain\VariantCombinations;
use App\Shared\Domain\Money;

final readonly class ProductBatchPatch
{
    public function __construct(
        private BatchUpdateProducts $command,
        private ?Category $category,
        private SellingRepricing $selling,
        private ?ChannelRepricing $repricing,
        private OfferedVariants $offered,
    ) {
    }

    public function applyTo(Product $product): void
    {
        if (null !== $this->command->sellingPriceCents) {
            $this->selling->reprice($product, Money::cents($this->command->sellingPriceCents));
        }
        $this->repricing?->applyTo($product);
        if (null !== $this->category) {
            $this->offered->classify($product, $this->category);
        }
        $this->changeVariants($product);
        $product->assertVariantChosen();
    }

    private function changeVariants(Product $product): void
    {
        $combinations = VariantCombinations::of($product->variants(), $product->category()->variants());
        foreach ($this->command->removeVariants as $variant) {
            $combinations = $combinations->removing(trim($variant));
        }
        foreach ($this->command->addVariants as $variant) {
            $combinations = $combinations->adding($variant);
        }
        if ($combinations->labels() !== $product->variants()) {
            $product->replaceVariants($combinations->labels());
        }
    }
}
