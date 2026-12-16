<?php

declare(strict_types=1);

namespace App\Product\Application\UpdateProduct;

use App\Product\Application\ChannelPricing;
use App\Product\Application\ProductTypeChoice;
use App\Product\Application\ReferenceAvailability;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use App\Stock\Application\StockKeeper;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private ProductTypeChoice $types,
        private ReferenceAvailability $availability,
        private StockKeeper $stock,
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
            $product->changeReference($command->reference);
        }
        $product->rename($command->name);
        $product->reprice(Money::cents($command->sellingPriceCents), $this->clock->now());
        $this->channelPricing->assign($product, $command->channelPrices);
        $product->replaceVariants(array_map($product->type()->offerVariant(...), $command->variants));
        $this->stock->followVariants($product);
        $product->alertBelow($command->lowStockThreshold);
        $type = $this->types->of($command->typeId);
        array_map($type->offerVariant(...), $product->variants());
        $product->classify($type);
        $product->assertVariantChosen();

        $this->transaction->commit();
    }
}
