<?php

declare(strict_types=1);

namespace App\Design\Application\WithdrawRendition;

use App\Design\Domain\DesignRepository;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class WithdrawRenditionHandler
{
    public function __construct(
        private DesignRepository $designs,
        private ProductRepository $products,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $renditionId): void
    {
        $design = $this->designs->get(Ulid::fromString($designId));
        $productId = $design->rendition(Ulid::fromString($renditionId))->productId();
        $design->withdraw(Ulid::fromString($renditionId), $this->clock->now());
        foreach ($this->products->getMany(null === $productId ? [] : [$productId]) as $product) {
            foreach ($design->variants()->archivedLabels() as $archived) {
                $product->archiveVariant($archived, false);
            }
        }
        $this->transaction->saveChanges();
    }
}
