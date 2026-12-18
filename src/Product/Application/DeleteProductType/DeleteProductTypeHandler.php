<?php

declare(strict_types=1);

namespace App\Product\Application\DeleteProductType;

use App\Design\Application\TypeDesigns;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Exception\TypeStillUsed;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\ProductTypeRepository;
use App\Shared\Application\Transaction;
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
        $this->transaction->saveChanges();
    }
}
