<?php

declare(strict_types=1);

namespace App\Product\Application\UpdateProduct;

use App\Product\Application\CategoryChoice;
use App\Product\Application\ChannelPricing;
use App\Product\Application\ReferenceAvailability;
use App\Product\Application\Variants\SoldVariants;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use App\Shared\Domain\Reference;
use App\Stock\Application\LowStockThresholds;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private CategoryChoice $categories,
        private ReferenceAvailability $availability,
        private SoldVariants $variants,
        private LowStockThresholds $thresholds,
        private ChannelPricing $channelPricing,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(UpdateProduct $command): void
    {
        $product = $this->products->get(Ulid::fromString($command->productId));

        if (null !== $command->reference) {
            $this->availability->assertAvailable($command->reference, $product);
            $product->changeReference(Reference::of($command->reference));
        }
        $product->rename($command->name);
        $category = $this->categories->of($command->categoryId);
        $this->variants->replace($product, $category, $command->variants);
        $this->thresholds->alertBelow([$product], $command->lowStockThreshold);
        $product->classify($category);
        $product->assertVariantChosen();
        $product->prices()->byFormat()->align($command->formatPrices, $this->clock->now());
        if ([] === $product->prices()->formats()) {
            $product->prices()->reprice(Money::cents($command->sellingPriceCents), $this->clock->now());
        }
        $this->channelPricing->assign($product, $command->channelPrices);

        $this->transaction->saveChanges();
    }
}
