<?php

declare(strict_types=1);

namespace App\Stock\Application\Restock;

use App\Order\Application\MissingCosts;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class RestockHandler
{
    public function __construct(
        private ProductRepository $products,
        private StockRepository $stock,
        private ClockInterface $clock,
        private MissingCosts $missingCosts,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(Restock $command): void
    {
        $product = $this->products->get(Ulid::fromString($command->productId));
        $item = $this->stock->for($product, $command->variant);
        $lot = $item->receive($command->quantity, Money::cents($command->totalPaidCents), LotOrigin::Purchase, $this->clock->now());
        $product->bought($lot->unitCost());
        $this->missingCosts->fill([$item]);

        $this->transaction->saveChanges();
    }
}
