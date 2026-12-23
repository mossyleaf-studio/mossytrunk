<?php

declare(strict_types=1);

namespace App\Design\Application\AttachProductToDesign;

use App\Design\Application\UndesignedProducts;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\FormatRepository;
use App\Product\Application\Variants\OfferProductsVariant;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class AttachProductToDesignHandler
{
    public function __construct(
        private UndesignedProducts $products,
        private FormatRepository $formats,
        private DesignRepository $designs,
        private OfferProductsVariant $offer,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId, string $designId, string $formatId): Ulid
    {
        $product = $this->products->get($productId);
        $design = $this->designs->get(Ulid::fromString($designId));
        $format = $this->formats->get(Ulid::fromString($formatId));
        $declared = $design->variants()->labels();
        $design->adopt($format, $product->id(), $product->name(), $product->sellingPrice(), $product->variants(), $this->clock->now());
        foreach (array_diff($design->variants()->labels(), $declared) as $variant) {
            ($this->offer)($design->productIds(), $variant);
        }
        $this->transaction->saveChanges();

        return $design->id();
    }
}
