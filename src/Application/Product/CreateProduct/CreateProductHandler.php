<?php

declare(strict_types=1);

namespace App\Application\Product\CreateProduct;

use App\Application\Product\ChannelPricing;
use App\Application\Product\ProductReferenceChoice;
use App\Application\Product\ProductTypeChoice;
use App\Application\Transaction;
use App\Application\WorkspaceContext;
use App\Domain\Product\Product;
use App\Domain\Product\ProductKind;
use App\Domain\Product\ProductRepository;
use App\Domain\Shared\Money;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class CreateProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private ProductTypeChoice $types,
        private ProductReferenceChoice $references,
        private Transaction $transaction,
        private WorkspaceContext $workspace,
        private ChannelPricing $channelPricing,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateProduct $command): Ulid
    {
        $type = $this->types->of($command->typeId);

        $product = match ($command->kind) {
            ProductKind::Article => Product::create($this->workspace->current(), $this->references->of($command->reference, $type, $command->name), $command->name, Money::cents($command->sellingPriceCents), $type, $this->clock->now(), $command->variants),
            ProductKind::Supply => Product::supply($this->workspace->current(), $this->references->of($command->reference, $type, $command->name), $command->name, $type, $this->clock->now(), $command->variants),
        };

        $product->assertVariantChosen();
        $product->alertBelow($command->lowStockThreshold);
        $this->channelPricing->assign($product, $command->channelPrices);
        $this->products->add($product);
        $this->transaction->commit();

        return $product->id();
    }
}
