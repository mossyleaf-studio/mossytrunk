<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Design\Application\TypeDesigns;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\ProductTypeRepository;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\Transaction;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class RenameTypeVariantHandler
{
    public function __construct(
        private ProductTypeRepository $types,
        private ProductRepository $products,
        private TypeDesigns $designs,
        private DiscountTargetUpkeep $discountTargets,
        private VariantRelabelling $relabelling,
        private AtomicChange $atomically,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $typeId, string $from, string $to): void
    {
        $type = $this->types->get(Ulid::fromString($typeId));
        $current = $type->renameVariant($from, $to);
        $to = VariantLabel::clean($to);

        $products = $this->products->ofType($type);
        $productIds = array_map(static fn (Product $product): Ulid => $product->id(), $products);
        foreach ($products as $product) {
            $product->renameVariant($current, $to);
        }
        $this->designs->variantRenamed($type, $current, $to);
        $this->discountTargets->variantRenamed($type, $productIds, $current, $to);

        $this->atomically->apply(function () use ($productIds, $current, $to): void {
            $this->relabelling->relabel($productIds, $current, $to);
            $this->transaction->commit();
        });
    }
}
