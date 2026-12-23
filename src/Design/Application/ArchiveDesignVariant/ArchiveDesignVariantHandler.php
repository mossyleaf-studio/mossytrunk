<?php

declare(strict_types=1);

namespace App\Design\Application\ArchiveDesignVariant;

use App\Design\Domain\DesignRepository;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class ArchiveDesignVariantHandler
{
    public function __construct(
        private DesignRepository $designs,
        private ProductRepository $products,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $variant, bool $archived): void
    {
        $design = $this->designs->get(Ulid::fromString($designId));
        $current = $design->variants()->known($variant, $design->name());
        $design->declareVariants($design->variants()->archiving($current, $archived));
        foreach ($this->products->findByIds($design->productIds()) as $product) {
            $product->archiveVariant($current, $archived);
        }
        $this->transaction->saveChanges();
    }
}
