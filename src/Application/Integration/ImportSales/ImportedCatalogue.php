<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

final readonly class ImportedCatalogue
{
    public function __construct(
        public CatalogueIndex $index,
        public CatalogueGrowth $growth,
    ) {
    }
}
