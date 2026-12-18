<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\ExternalSale;
use App\Order\Domain\OrderedItem;
use App\Shared\Application\AtomicChange;

final readonly class ImportSalesHandler
{
    public function __construct(
        private ConnectionOpening $opening,
        private ServiceSales $serviceSales,
        private ExternalItemResolution $resolution,
        private ImportedCatalogues $catalogues,
        private SalesImports $imports,
        private ImportedOrderPlacement $placement,
        private AtomicChange $atomically,
    ) {
    }

    public function __invoke(string $service): ImportReport
    {
        $opened = $this->opening->ofService($service);
        $sales = $this->serviceSales->read($opened);

        return $this->atomically->apply(fn (): ImportReport => $this->import($this->serviceSales->settle($opened, $sales)));
    }

    private function import(FetchedSales $fetched): ImportReport
    {
        $catalogue = $this->catalogues->create();
        $import = $this->imports->start($fetched, $this->resolution->resolver($catalogue, $fetched->connection, $fetched->description->linePrices));
        $outcomes = new ImportOutcomes($fetched->sales, array_map(fn (ExternalSale $sale): SaleOutcome => $this->importSale($sale, $import), $fetched->toImport));
        $fetched->connection->waitFrom($outcomes->oldestWaiting());

        return $outcomes->report($fetched, $catalogue->growth, $import->resolver);
    }

    private function importSale(ExternalSale $sale, SalesImport $import): SaleOutcome
    {
        if ([] === $sale->lines) {
            return SaleOutcome::WithoutItems;
        }
        $items = self::itemsOf($sale, $import->resolver);
        $event = $import->needsEvent ? $import->eventCovering($sale->placedAt) : null;
        if ($import->needsEvent && null === $event) {
            return SaleOutcome::WithoutEvent;
        }
        if (null === $items) {
            return SaleOutcome::WaitingForItems;
        }
        $this->placement->place($sale, $event, $items, $import);

        return SaleOutcome::Imported;
    }

    /**
     * @return list<OrderedItem>|null
     */
    private static function itemsOf(ExternalSale $sale, ExternalItemResolver $resolver): ?array
    {
        $items = [];
        $resolved = true;
        foreach ($sale->lines as $line) {
            $ordered = $resolver->resolve($line, $sale->placedAt);
            if (null === $ordered) {
                $resolved = false;
                continue;
            }
            array_push($items, ...$ordered);
        }

        return $resolved ? $items : null;
    }
}
