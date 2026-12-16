<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Application\CreateProductType\MiscellaneousType;
use App\Product\Domain\ProductType;
use App\Product\Domain\ProductTypeRepository;
use Symfony\Component\Uid\Ulid;

final readonly class ProductTypeChoice
{
    public function __construct(
        private ProductTypeRepository $types,
        private MiscellaneousType $miscellaneous,
    ) {
    }

    public function of(?string $typeId): ProductType
    {
        return null === $typeId || '' === $typeId ? $this->miscellaneous->get() : $this->types->get(Ulid::fromString($typeId));
    }
}
