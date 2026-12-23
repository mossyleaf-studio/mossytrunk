<?php

declare(strict_types=1);

namespace App\Design\Application\AdjustRendition;

use App\Design\Domain\DesignRepository;
use App\Product\Application\CategoryFormats;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class AdjustRenditionHandler
{
    public function __construct(
        private DesignRepository $designs,
        private CategoryFormats $categoryFormats,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(AdjustRendition $command): void
    {
        $design = $this->designs->get(Ulid::fromString($command->designId));
        $renditionId = Ulid::fromString($command->renditionId);
        $category = $design->rendition($renditionId)->format()->category();
        $variants = $this->categoryFormats->gaining($category, static fn (): array => $category->offerVariants($command->variants));
        $design->adjust($renditionId, $command->productName, Money::cents($command->sellingPriceCents), $variants);
        $this->transaction->saveChanges();
    }
}
