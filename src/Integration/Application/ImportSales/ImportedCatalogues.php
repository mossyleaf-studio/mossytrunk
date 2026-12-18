<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\CatalogueIndex;
use App\Product\Application\CreateProductType\MiscellaneousType;
use App\Product\Application\CreateProductType\ProductTypeCreator;
use App\Product\Application\NewProducts;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\ProductTypeRepository;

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
