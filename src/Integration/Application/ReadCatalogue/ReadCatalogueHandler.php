<?php

declare(strict_types=1);

namespace App\Integration\Application\ReadCatalogue;

use App\Integration\Application\CatalogueReading;
use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\Connectors;
use App\Integration\Application\ImportCatalogue\CatalogueImportReport;
use App\Integration\Application\ImportCatalogue\CatalogueLinker;
use App\Shared\Application\AtomicChange;

final readonly class ReadCatalogueHandler
{
    public function __construct(
        private Connectors $connectors,
        private ConnectionOpening $opening,
        private CatalogueLinker $linker,
        private AtomicChange $atomically,
    ) {
    }

    public function __invoke(string $service): CatalogueImportReport
    {
        $connector = $this->connectors->capable($service, CatalogueReading::class);
        $description = $connector->describe();
        $opened = $this->opening->of($connector);
        $lines = iterator_to_array($connector->catalogueLines($opened->credentials), false);

        return $this->atomically->apply(fn (): CatalogueImportReport => $this->linker->link($opened->connection, $description, $lines));
    }
}
