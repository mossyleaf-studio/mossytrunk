<?php

declare(strict_types=1);

namespace App\Product\Application\RestoreProductType;

use App\Product\Domain\ProductTypeRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class RestoreProductTypeHandler
{
    public function __construct(
        private ProductTypeRepository $types,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $typeId): void
    {
        $this->types->get(Ulid::fromString($typeId))->restore();
        $this->transaction->saveChanges();
    }
}
