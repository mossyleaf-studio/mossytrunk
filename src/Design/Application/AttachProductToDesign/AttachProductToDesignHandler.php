<?php

declare(strict_types=1);

namespace App\Design\Application\AttachProductToDesign;

use App\Design\Application\ProductAdoption;
use App\Design\Application\UndesignedProducts;
use App\Design\Domain\DesignRepository;
use App\Product\Application\Variants\OfferProductsVariant;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class AttachProductToDesignHandler
{
    public function __construct(
        private UndesignedProducts $products,
        private ProductAdoption $adoption,
        private DesignRepository $designs,
        private OfferProductsVariant $offer,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId, string $designId): Ulid
    {
        $product = $this->products->get($productId);
        $design = $this->designs->get(Ulid::fromString($designId));
        foreach ($this->adoption->adopt($design, $product) as $variant) {
            ($this->offer)($design->productIds(), $variant);
        }
        $this->transaction->saveChanges();

        return $design->id();
    }
}
