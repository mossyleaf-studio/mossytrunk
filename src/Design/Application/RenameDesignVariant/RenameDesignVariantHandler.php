<?php

declare(strict_types=1);

namespace App\Design\Application\RenameDesignVariant;

use App\Design\Domain\DesignRepository;
use App\Product\Application\Variants\RenameProductsVariant;
use App\Shared\Application\Transaction;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class RenameDesignVariantHandler
{
    public function __construct(
        private DesignRepository $designs,
        private RenameProductsVariant $rename,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $from, string $to): void
    {
        $design = $this->designs->get(Ulid::fromString($designId));
        $current = $design->variants()->known($from, $design->name());
        $design->declareVariants($design->variants()->renamed($current, $to));
        ($this->rename)($design->productIds(), $current, VariantLabel::clean($to));
        $this->transaction->saveChanges();
    }
}
