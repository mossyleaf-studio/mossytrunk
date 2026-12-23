<?php

declare(strict_types=1);

namespace App\Product\Application\CreateCategory;

use App\Product\Domain\Category;
use App\Shared\Application\Transaction;

final readonly class CreateCategoryHandler
{
    public function __construct(
        private CategoryCreator $creator,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param list<string> $variants
     */
    public function __invoke(string $name, ?string $color = null, ?string $code = null, array $variants = [], bool $prefixesNames = true): Category
    {
        $category = $this->creator->create($name, $color, $code, $variants, $prefixesNames);
        $this->transaction->saveChanges();

        return $category;
    }
}
