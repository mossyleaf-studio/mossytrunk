<?php

declare(strict_types=1);

namespace App\Design\Application\AttachProductToDesign;

use App\Design\Application\UndesignedProducts;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\GabaritRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class AttachProductToDesignHandler
{
    public function __construct(
        private UndesignedProducts $products,
        private GabaritRepository $gabarits,
        private DesignRepository $designs,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId, string $designId, string $gabaritId): Ulid
    {
        $product = $this->products->get($productId);
        $design = $this->designs->get(Ulid::fromString($designId));
        $gabarit = $this->gabarits->get(Ulid::fromString($gabaritId));
        $design->adopt($gabarit, $product->id(), $product->name(), $product->sellingPrice(), $gabarit->type()->offerVariants($product->variants()), $this->clock->now());
        $this->transaction->saveChanges();

        return $design->id();
    }
}
