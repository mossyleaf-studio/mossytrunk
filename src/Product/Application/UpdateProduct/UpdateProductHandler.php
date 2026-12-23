<?php

declare(strict_types=1);

namespace App\Product\Application\UpdateProduct;

use App\Product\Application\CategoryChoice;
use App\Product\Application\ChannelPricing;
use App\Product\Application\ReferenceAvailability;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use App\Shared\Domain\Reference;
use App\Stock\Application\LowStockThresholds;
use App\Stock\Application\VariantStock;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private CategoryChoice $categories,
        private ReferenceAvailability $availability,
        private VariantStock $stock,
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
        $product->prices()->reprice(Money::cents($command->sellingPriceCents), $this->clock->now());
        $this->channelPricing->assign($product, $command->channelPrices);
        $category = $this->categories->of($command->categoryId);
        $product->replaceVariants(array_map($category->offerVariant(...), $command->variants));
        $this->stock->followVariants($product);
        $this->thresholds->alertBelow([$product], $command->lowStockThreshold);
        $product->classify($category);
        $product->assertVariantChosen();

        $this->transaction->saveChanges();
    }
}
