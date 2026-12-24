<?php

declare(strict_types=1);

namespace App\Product\Application\CreateProduct;

use App\Product\Application\CategoryChoice;
use App\Product\Application\ChannelPricing;
use App\Product\Application\ProductReferenceChoice;
use App\Product\Domain\Product;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\VariantLengths;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use App\Stock\Application\LowStockThresholds;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class CreateProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private CategoryChoice $categories,
        private ProductReferenceChoice $references,
        private Transaction $transaction,
        private LowStockThresholds $thresholds,
        private ChannelPricing $channelPricing,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateProduct $command): Ulid
    {
        $category = $this->categories->of($command->categoryId);

        $variants = $category->spellSold($command->variants);
        VariantLengths::assertFit($variants, $category->variants());

        $product = match ($command->kind) {
            ProductKind::Article => Product::create($category->workspace(), $this->references->of($command->reference, $category, $command->name), $command->name, Money::cents($command->sellingPriceCents ?? min($command->formatPrices ?: [0])), $category, $this->clock->now(), $variants),
            ProductKind::Supply => Product::supply($category->workspace(), $this->references->of($command->reference, $category, $command->name), $command->name, $category, $this->clock->now(), $variants),
        };

        $product->assertVariantChosen();
        $usual = null === $command->sellingPriceCents && ProductKind::Article === $command->kind ? $category->usualPrices() : [];
        $product->prices()->byFormat()->start($command->formatPrices + $usual);
        $this->channelPricing->assign($product, $command->channelPrices);
        $this->products->add($product);
        $this->thresholds->alertBelow([$product], $command->lowStockThreshold);
        $this->transaction->saveChanges();

        return $product->id();
    }
}
