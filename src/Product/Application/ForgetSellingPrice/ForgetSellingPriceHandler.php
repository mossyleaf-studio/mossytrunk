<?php

declare(strict_types=1);

namespace App\Product\Application\ForgetSellingPrice;

use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class ForgetSellingPriceHandler
{
    public function __construct(
        private ProductRepository $products,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId, string $changeId): void
    {
        $this->products->get(Ulid::fromString($productId))->prices()->forget(Ulid::fromString($changeId));
        $this->transaction->saveChanges();
    }
}
