<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Application\Exception\IncompleteImport;
use App\Integration\Application\Exception\PublicationInProgress;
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
        private PublicationLock $lock,
    ) {
    }

    /**
     * @return array{sales: ImportReport, catalogue: PublishedCatalogue}
     */
    public function __invoke(string $service, bool $requireNamedOrders = false): array
    {
        $label = $this->connectors->capable($service, CataloguePublishing::class)->describe()->label;
        if (!$this->lock->acquire($service)) {
            throw new PublicationInProgress($label);
        }

        try {
            $sales = ($this->import)($service);
            if ($requireNamedOrders && $sales->ordersUnnamed() > 0) {
                throw new IncompleteImport($label, $sales->ordersUnnamed());
            }

            return ['sales' => $sales, 'catalogue' => ($this->publish)($service, $sales->leftOut)];
        } finally {
            $this->lock->release($service);
        }
    }
}
