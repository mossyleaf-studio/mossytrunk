<?php

declare(strict_types=1);

namespace App\Product\Application\DeleteProduct;

use App\Product\Application\ProductDeletion;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private ProductDeletion $deletion,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId): void
    {
        $this->deletion->delete($this->products->get(Ulid::fromString($productId)));
        $this->transaction->saveChanges();
    }
}
