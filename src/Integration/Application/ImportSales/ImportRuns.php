<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\AddedConnection;
use App\Integration\Application\SalesConnector;

final readonly class ImportRuns
{
    public function __construct(
        private AddedConnection $addedConnections,
        private ExternalItemResolution $resolution,
        private ImportedCatalogues $catalogues,
        private SalesImports $imports,
        private SaleImporter $importer,
    ) {
    }

    public function start(FetchedSales $fetched, SalesConnector $connector): ImportRun
    {
        return new ImportRun($fetched, $connector, $this->addedConnections, $this->resolution, $this->catalogues, $this->imports, $this->importer);
    }
}
