<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\AddedConnection;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\SalesConnector;

final class ImportRun
{
    private const int SALES_HELD_AT_MOST = 100;

    private int $accepted = 0;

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
        private readonly SaleImporter $importer,
    ) {
        $this->kept = new ImportTally();
    }

    public function attempt(ExternalSale $sale, SaleAttempts $attempts): SaleOutcome
    {
        $import = $this->current();
        $outcome = SaleOutcome::Refused;
        $accepted = $attempts->attempt([$sale], function () use ($sale, $import, &$outcome): void {
            $outcome = $this->importer->import($sale, $import);
        });
        if (!$accepted) {
            $this->discard();

            return $outcome;
        }
        $this->keep();
        if (0 === ++$this->accepted % self::SALES_HELD_AT_MOST) {
            $attempts->forgetHeld();
            $this->discard();
        }

        return $outcome;
    }

    public function current(): SalesImport
    {
        if (null === $this->import) {
            $connection = $this->addedConnections->of($this->connector);
            $this->catalogue = $this->catalogues->create($this->kept);
            $resolver = $this->resolution->resolver($this->catalogue, $connection, $this->fetched->description->linePrices, $this->kept);
            $this->import = $this->imports->start($this->fetched, $connection, $resolver);
        }

        return $this->import;
    }

    public function growth(): CatalogueGrowth
    {
        return $this->catalogue->growth ?? throw new \LogicException('The import has not started.');
    }

    private function keep(): void
    {
        $this->kept = new ImportTally($this->growth()->createdProducts(), $this->growth()->categoriesCreatedCount(), $this->current()->resolver->memory->linksDropped());
    }

    private function discard(): void
    {
        $this->import = null;
        $this->catalogue = null;
    }
}
