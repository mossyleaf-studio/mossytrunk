<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\CatalogueIndex;
use App\Product\Application\CreateCategory\CategoryCreator;
use App\Product\Application\CreateCategory\MiscellaneousCategory;
use App\Product\Application\NewProducts;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\ProductRepository;

final readonly class ImportedCatalogues
{
    public function __construct(
        private ProductRepository $products,
        private NewProducts $newProducts,
        private CategoryRepository $categories,
        private CategoryCreator $categoryCreator,
        private MiscellaneousCategory $miscellaneous,
    ) {
    }

    public function create(ImportTally $kept = new ImportTally()): ImportedCatalogue
    {
        $index = new CatalogueIndex($this->products);

        return new ImportedCatalogue($index, new CatalogueGrowth($index, $this->newProducts, $this->categories, $this->categoryCreator, $this->miscellaneous, $kept));
    }
}
