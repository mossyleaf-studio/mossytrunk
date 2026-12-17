<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Application\ImportSales\ImportReport;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Application\PublishCatalogue\PublishCatalogueHandler;
use App\Integration\Application\PublishCatalogue\PublishedCatalogue;

final readonly class CataloguePublication
{
    public function __construct(
        private Connectors $connectors,
        private ImportSalesHandler $import,
        private PublishCatalogueHandler $publish,
    ) {
    }

    /**
     * @return array{sales: ImportReport, catalogue: PublishedCatalogue}
     */
    public function __invoke(string $service): array
    {
        $this->connectors->capable($service, CataloguePublishing::class);
        $sales = ($this->import)($service);

        return ['sales' => $sales, 'catalogue' => ($this->publish)($service)];
    }
}
