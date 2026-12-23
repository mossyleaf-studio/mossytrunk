<?php

declare(strict_types=1);

namespace App\Product\Application\BatchUpdateProducts;

use App\Product\Application\CategoryChoice;
use App\Product\Application\OfferedVariants;
use App\Product\Application\Variants\SoldVariants;
use App\Product\Domain\ProductRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use App\Stock\Application\LowStockThresholds;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class BatchUpdateProductsHandler
{
    public function __construct(
        private ProductRepository $products,
        private CategoryChoice $categories,
        private SoldVariants $variants,
        private LowStockThresholds $thresholds,
        private SalesChannelRepository $channels,
        private ClockInterface $clock,
        private OfferedVariants $offered,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(BatchUpdateProducts $command): int
    {
        $category = $command->changeCategory ? $this->categories->of($command->categoryId) : null;
        $now = $this->clock->now();
        $selling = SellingRepricing::since($command->priceSinceDay, $now);
        $repricing = null === $command->channelPrice ? null : ChannelRepricing::of($command->channelPrice, $this->channels, $selling, $now);

        $patch = new ProductBatchPatch($command, $category, $selling, $repricing, $this->offered, $now);
        $products = $this->products->getMany(array_map(Ulid::fromString(...), array_values(array_unique($command->productIds))));
        $former = [];
        foreach ($products as $product) {
            $former[(string) $product->id()] = [$product->category(), $product->variants()];
            $patch->applyTo($product);
        }
        $this->variants->follow($products, $former);
        if (null !== $command->lowStockThreshold) {
            $this->thresholds->alertBelow($products, $command->lowStockThreshold);
        }

        $this->transaction->saveChanges();

        return \count($products);
    }
}
