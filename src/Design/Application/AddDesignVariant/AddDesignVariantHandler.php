<?php

declare(strict_types=1);

namespace App\Design\Application\AddDesignVariant;

use App\Design\Domain\DesignRepository;
use App\Product\Application\Variants\OfferProductsVariant;
use App\Shared\Application\Transaction;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class AddDesignVariantHandler
{
    public function __construct(
        private DesignRepository $designs,
        private OfferProductsVariant $offer,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $variant): void
    {
        $design = $this->designs->get(Ulid::fromString($designId));
        $design->declareVariants($design->variants()->with($variant));
        ($this->offer)($design->productIds(), VariantLabel::clean($variant));
        $this->transaction->saveChanges();
    }
}
