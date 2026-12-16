<?php

declare(strict_types=1);

namespace App\Application\Product\BatchUpdateProducts;

use App\Application\Product\ProductTypeChoice;
use App\Application\Stock\StockKeeper;
use App\Application\Transaction;
use App\Domain\Product\ProductRepository;
use App\Domain\Sales\SalesChannelRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class BatchUpdateProductsHandler
{
    public function __construct(
        private ProductRepository $products,
        private ProductTypeChoice $types,
        private StockKeeper $stock,
        private SalesChannelRepository $channels,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(BatchUpdateProducts $command): int
    {
        $type = $command->changeType ? $this->types->of($command->typeId) : null;
        $now = $this->clock->now();
        $selling = SellingRepricing::since($command->priceSinceDay, $now);
        $repricing = null === $command->channelPrice ? null : ChannelRepricing::of($command->channelPrice, $this->channels, $selling, $now);

        $patch = new ProductBatchPatch($command, $type, $selling, $repricing);
        $products = $this->products->getMany(array_map(Ulid::fromString(...), array_values(array_unique($command->productIds))));
        foreach ($products as $product) {
            $patch->applyTo($product);
        }
        $this->stock->followVariantsOf($products);

        $this->transaction->commit();

        return \count($products);
    }
}
