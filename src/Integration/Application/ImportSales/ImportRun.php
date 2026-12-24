<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\AddedConnection;
use App\Integration\Application\SalesConnector;

final class ImportRun
{
    private ?SalesImport $import = null;

    private ?ImportedCatalogue $catalogue = null;

    private ImportTally $kept;

    public function __construct(
        private readonly FetchedSales $fetched,
        private readonly SalesConnector $connector,
        private readonly AddedConnection $addedConnections,
        private readonly ExternalItemResolution $resolution,
        private readonly ImportedCatalogues $catalogues,
        private readonly SalesImports $imports,
    ) {
        $this->kept = new ImportTally();
    }

    public function current(): SalesImport
    {
        if (null === $this->import) {
            $connection = $this->addedConnections->of($this->connector);
            $this->catalogue = $this->catalogues->create($this->kept);
            $resolver = $this->resolution->resolver($this->catalogue, $connection, $this->fetched->description->linePrices, $this->kept->linksDropped);
            $this->import = $this->imports->start($this->fetched, $connection, $resolver);
        }

        return $this->import;
    }

    public function growth(): CatalogueGrowth
    {
        $this->current();

        return $this->catalogue->growth ?? throw new \LogicException('The import has not started.');
    }

    public function keep(): void
    {
        $this->kept = new ImportTally($this->growth()->createdProducts(), $this->growth()->categoriesCreatedCount(), $this->current()->resolver->memory->linksDropped());
    }

    public function discard(): void
    {
        $this->import = null;
        $this->catalogue = null;
    }
}
