<?php

declare(strict_types=1);

namespace App\Product\Application\CreateProductType;

use App\Product\Domain\ProductType;
use App\Shared\Application\Transaction;

final readonly class CreateProductTypeHandler
{
    public function __construct(
        private ProductTypeCreator $creator,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param list<string> $variants
     */
    public function __invoke(string $name, ?string $color = null, ?string $code = null, array $variants = [], bool $prefixesNames = true): ProductType
    {
        $type = $this->creator->create($name, $color, $code, $variants, $prefixesNames);
        $this->transaction->saveChanges();

        return $type;
    }
}
