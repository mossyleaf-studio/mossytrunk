<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Product\CreateProductType\MiscellaneousType;
use App\Application\Product\CreateProductType\ProductTypeCreator;
use App\Application\Product\NewProducts;
use App\Domain\Product\ProductRepository;
use App\Domain\Product\ProductTypeRepository;

final readonly class ImportedCatalogues
{
    public function __construct(
        private ProductRepository $products,
        private NewProducts $newProducts,
        private ProductTypeRepository $types,
        private ProductTypeCreator $typeCreator,
        private MiscellaneousType $miscellaneous,
    ) {
    }

    public function create(): ImportedCatalogue
    {
        $index = new CatalogueIndex($this->products);

        return new ImportedCatalogue($index, new CatalogueGrowth($index, $this->newProducts, $this->types, $this->typeCreator, $this->miscellaneous));
    }
}
