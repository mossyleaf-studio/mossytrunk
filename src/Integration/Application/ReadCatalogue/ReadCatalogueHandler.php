<?php

declare(strict_types=1);

namespace App\Integration\Application\ReadCatalogue;

use App\Integration\Application\CatalogueReading;
use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\Connectors;
use App\Integration\Application\ImportCatalogue\CatalogueImportReport;
use App\Integration\Application\ImportCatalogue\CatalogueLinker;
use App\Shared\Application\Transaction;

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
