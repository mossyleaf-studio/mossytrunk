<?php

declare(strict_types=1);

namespace App\Product\Application\DeleteProducts;

use App\Product\Application\ProductDeletion;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteProductsHandler
{
    public function __construct(
        private ProductRepository $products,
        private ProductDeletion $deletion,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(DeleteProducts $command): int
    {
        $products = array_map(fn (string $id): Product => $this->products->get(Ulid::fromString($id)), array_values(array_unique($command->productIds)));
        $this->deletion->delete(...$products);
        $this->transaction->saveChanges();

        return \count($products);
    }
}
