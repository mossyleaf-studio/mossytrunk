<?php

declare(strict_types=1);

namespace App\Product\Application\CreateProductType;

use App\Product\Domain\ProductType;
use App\Product\Domain\ProductTypeRepository;
use App\Shared\Application\Translator;

final readonly class MiscellaneousType
{
    public function __construct(
        private ProductTypeRepository $types,
        private ProductTypeCreator $creator,
        private Translator $translator,
    ) {
    }

    public function get(): ProductType
    {
        $name = $this->translator->trans('product_type.miscellaneous');

        return $this->types->findByName($name) ?? $this->creator->create($name, prefixesNames: false);
    }
}
