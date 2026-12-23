<?php

declare(strict_types=1);

namespace App\Product\Application\PriceCategory;

use App\Product\Domain\CategoryRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class PriceCategoryHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param array<string, int> $usualPrices cents by format, '' without formats
     */
    public function __invoke(string $categoryId, array $usualPrices): void
    {
        $this->categories->get(Ulid::fromString($categoryId))->priceUsually($usualPrices);
        $this->transaction->saveChanges();
    }
}
