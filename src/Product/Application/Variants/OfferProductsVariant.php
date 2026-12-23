<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Product\Application\OfferedVariants;
use App\Product\Domain\ProductRepository;
use App\Stock\Application\VariantStock;
use Symfony\Component\Uid\Ulid;

final readonly class OfferProductsVariant
{
    public function __construct(
        private ProductRepository $products,
        private OfferedVariants $offered,
        private VariantStock $stock,
    ) {
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function __invoke(array $productIds, string $variant): void
    {
        $products = array_values($this->products->findByIds($productIds));
        foreach ($products as $product) {
            if (null === $product->variantNamed($variant)) {
                $product->category()->unarchiveVariants([$variant]);
                $this->offered->add($product, $variant);
            }
            $product->archiveVariant($variant, false);
        }
        $this->stock->followVariantsOf($products);
    }
}
