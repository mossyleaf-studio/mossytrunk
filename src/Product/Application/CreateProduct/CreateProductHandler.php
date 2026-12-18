<?php

declare(strict_types=1);

namespace App\Product\Application\CreateProduct;

use App\Product\Application\ChannelPricing;
use App\Product\Application\ProductReferenceChoice;
use App\Product\Application\ProductTypeChoice;
use App\Product\Domain\Product;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use App\Stock\Application\LowStockThresholds;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class CreateProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private ProductTypeChoice $types,
        private ProductReferenceChoice $references,
        private Transaction $transaction,
        private LowStockThresholds $thresholds,
        private ChannelPricing $channelPricing,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateProduct $command): Ulid
    {
        $type = $this->types->of($command->typeId);

        $variants = array_map($type->offerVariant(...), $command->variants);

        $product = match ($command->kind) {
            ProductKind::Article => Product::create($type->workspace(), $this->references->of($command->reference, $type, $command->name), $command->name, Money::cents($command->sellingPriceCents), $type, $this->clock->now(), $variants),
            ProductKind::Supply => Product::supply($type->workspace(), $this->references->of($command->reference, $type, $command->name), $command->name, $type, $this->clock->now(), $variants),
        };

        $product->assertVariantChosen();
        $this->channelPricing->assign($product, $command->channelPrices);
        $this->products->add($product);
        $this->thresholds->alertBelow([$product], $command->lowStockThreshold);
        $this->transaction->saveChanges();

        return $product->id();
    }
}
