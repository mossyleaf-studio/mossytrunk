<?php

declare(strict_types=1);

namespace App\Application\Product\DeleteProductType;

use App\Application\Design\TypeDesigns;
use App\Application\Discount\DiscountTargetUpkeep;
use App\Application\Transaction;
use App\Domain\Product\Exception\TypeStillUsed;
use App\Domain\Product\ProductRepository;
use App\Domain\Product\ProductTypeRepository;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteProductTypeHandler
{
    public function __construct(
        private ProductTypeRepository $types,
        private ProductRepository $products,
        private TypeDesigns $designs,
        private DiscountTargetUpkeep $discountTargets,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $typeId): void
    {
        $type = $this->types->get(Ulid::fromString($typeId));

        $products = \count($this->products->ofType($type));
        $gabarits = $this->designs->gabaritCount($type);
        if ($products > 0 || $gabarits > 0) {
            throw new TypeStillUsed($type->name(), $products, $gabarits);
        }

        $this->discountTargets->typeRemoved($type);
        $this->types->remove($type);
        $this->transaction->commit();
    }
}
