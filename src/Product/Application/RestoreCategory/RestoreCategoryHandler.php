<?php

declare(strict_types=1);

namespace App\Product\Application\RestoreCategory;

use App\Product\Domain\CategoryRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class RestoreCategoryHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $categoryId): void
    {
        $this->categories->get(Ulid::fromString($categoryId))->restore();
        $this->transaction->saveChanges();
    }
}
