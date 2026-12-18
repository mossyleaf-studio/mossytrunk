<?php

declare(strict_types=1);

namespace App\Product\Application\RestoreProduct;

use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class RestoreProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId): void
    {
        $this->products->get(Ulid::fromString($productId))->restore();
        $this->transaction->saveChanges();
    }
}
