<?php

declare(strict_types=1);

namespace App\Product\Application\BatchUpdateProducts;

use App\Product\Domain\Product;
use App\Product\Domain\ProductType;
use App\Shared\Domain\Money;

final readonly class ProductBatchPatch
{
    public function __construct(
        private BatchUpdateProducts $command,
        private ?ProductType $type,
        private SellingRepricing $selling,
        private ?ChannelRepricing $repricing,
    ) {
    }

    public function applyTo(Product $product): void
    {
        if (null !== $this->command->sellingPriceCents) {
            $this->selling->reprice($product, Money::cents($this->command->sellingPriceCents));
        }
        $this->repricing?->applyTo($product);
        if (null !== $this->command->lowStockThreshold) {
            $product->alertBelow($this->command->lowStockThreshold);
        }
        if (null !== $this->type) {
            $product->classify($this->type);
        }
        $this->changeVariants($product);
        $product->assertVariantChosen();
    }

    private function changeVariants(Product $product): void
    {
        foreach ($this->command->removeVariants as $variant) {
            $product->removeVariant(trim($variant));
        }
        foreach ($this->command->addVariants as $variant) {
            if (!$product->hasVariant(trim($variant))) {
                $product->addVariant($variant);
            }
        }
    }
}
