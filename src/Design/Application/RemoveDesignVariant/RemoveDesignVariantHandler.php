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

    public function __invoke(string $designId, string $label): void
    {
        $design = $this->designs->get(Ulid::fromString($designId));
        $current = $design->variants()->known($label, $design->name());
        ($this->withdraw)($design->productIds(), $current);
        $design->declareVariants($design->variants()->without($current));
        $this->transaction->saveChanges();
    }
}
