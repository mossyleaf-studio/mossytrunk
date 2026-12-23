<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Product\Domain\ProductRepository;
use App\Product\Domain\VariantCombinations;
use Symfony\Component\Uid\Ulid;

final readonly class OfferProductsVariant
{
    public function __construct(
        private ProductRepository $products,
        private RecombinedProducts $recombined,
    ) {
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function __invoke(array $productIds, string $option): void
    {
        ($this->recombined)($this->products->getMany($productIds), $option, static fn (VariantCombinations $combinations): VariantCombinations => $combinations->adding($option));
    }
}
