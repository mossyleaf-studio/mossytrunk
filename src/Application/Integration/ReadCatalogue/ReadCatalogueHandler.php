<?php

declare(strict_types=1);

namespace App\Application\Integration\ReadCatalogue;

use App\Application\Integration\CatalogueReading;
use App\Application\Integration\ConnectionOpening;
use App\Application\Integration\Connectors;
use App\Application\Integration\ImportCatalogue\CatalogueImportReport;
use App\Application\Integration\ImportCatalogue\CatalogueLinker;
use App\Application\Transaction;

final readonly class ReadCatalogueHandler
{
    public function __construct(
        private Connectors $connectors,
        private ConnectionOpening $opening,
        private CatalogueLinker $linker,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $service): CatalogueImportReport
    {
        $connector = $this->connectors->capable($service, CatalogueReading::class);
        $description = $connector->describe();
        $opened = $this->opening->of($connector);
        $this->transaction->commit();
        $report = $this->linker->link($opened->connection, $description, $connector->catalogueLines($opened->credentials));
        $this->transaction->commit();

        return $report;
    }
}
