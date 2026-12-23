<?php

declare(strict_types=1);

namespace App\Design\Application\RemoveDesignVariant;

use App\Design\Domain\DesignRepository;
use App\Product\Application\Variants\WithdrawProductsVariant;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class RemoveDesignVariantHandler
{
    public function __construct(
        private DesignRepository $designs,
        private WithdrawProductsVariant $withdraw,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $variant): void
    {
        $design = $this->designs->get(Ulid::fromString($designId));
        $removed = $design->variants()->known($variant, $design->name());
        $design->declareVariants($design->variants()->without($removed));
        ($this->withdraw)($design->productIds(), $removed);
        $this->transaction->saveChanges();
    }
}
