<?php

declare(strict_types=1);

namespace App\Application\Product\Variants;

use App\Application\Design\TypeDesigns;
use App\Application\Discount\DiscountTargetUpkeep;
use App\Application\Transaction;
use App\Domain\Product\Product;
use App\Domain\Product\ProductRepository;
use App\Domain\Product\ProductTypeRepository;
use App\Domain\Shared\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class RenameTypeVariantHandler
{
    public function __construct(
        private ProductTypeRepository $types,
        private ProductRepository $products,
        private TypeDesigns $designs,
        private DiscountTargetUpkeep $discountTargets,
        private VariantRelabelling $relabelling,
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

        $this->relabelling->relabel($productIds, $current, $to);
        $this->transaction->commit();
    }
}
