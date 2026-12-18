<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportCatalogue;

use App\Integration\Application\AddedConnection;
use App\Integration\Application\CatalogueImporting;
use App\Integration\Application\Connectors;
use App\Shared\Application\Transaction;

final readonly class ImportCatalogueHandler
{
    public function __construct(
        private Connectors $connectors,
        private AddedConnection $addedConnections,
        private CatalogueLinker $linker,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $service, string $file): CatalogueImportReport
    {
        $connector = $this->connectors->capable($service, CatalogueImporting::class);
        $description = $connector->describe();
        $connection = $this->addedConnections->of($connector);

        $report = $this->linker->link($connection, $description, $connector->catalogueLines($file));
        $this->transaction->saveChanges();

        return $report;
    }
}
