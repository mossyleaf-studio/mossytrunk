<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\ExternalSale;
use App\Order\Domain\OrderedItem;
use App\Shared\Application\AtomicChange;
use App\Shared\Domain\BusinessTime;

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

        return $this->atomically->apply(fn (): ImportReport => $this->import($service, $this->serviceSales->settle($opened, $sales)));
    }

    private function import(string $service, FetchedSales $fetched): ImportReport
    {
        $catalogue = $this->catalogues->create();
        $import = $this->imports->start($fetched, $this->resolution->resolver($catalogue, $fetched->connection, $fetched->description->linePrices));
        $outcomes = [];
        foreach ($fetched->toImport as $id => $sale) {
            $outcomes[$id] = $this->importSale($sale, $import);
        }

        $fetched->connection->waitFrom(self::oldestWaiting($fetched->sales, $outcomes));

        return new ImportReport(
            $service,
            $fetched->description->label,
            self::countOf(SaleOutcome::Imported, $outcomes),
            $fetched->alreadyImported,
            $catalogue->growth->createdCount(),
            $catalogue->growth->typesCreatedCount(),
            self::countOf(SaleOutcome::WithoutEvent, $outcomes),
            self::datesWithoutEvent($fetched->sales, $outcomes),
            self::countOf(SaleOutcome::WaitingForItems, $outcomes),
            $import->resolver->itemsToLink(),
            self::countOf(SaleOutcome::WithoutItems, $outcomes),
            $fetched->feesUpdated,
            $fetched->cancelled,
            $fetched->unreadable,
            $fetched->unreadableReferences,
        );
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

    /**
     * @param array<array-key, ExternalSale> $sales
     * @param array<array-key, SaleOutcome>  $outcomes
     */
    private static function oldestWaiting(array $sales, array $outcomes): ?\DateTimeImmutable
    {
        $waiting = array_keys(array_filter($outcomes, static fn (SaleOutcome $outcome): bool => SaleOutcome::WithoutEvent === $outcome || SaleOutcome::WaitingForItems === $outcome));

        return [] === $waiting ? null : min(array_map(static fn (int|string $id): \DateTimeImmutable => $sales[$id]->placedAt, $waiting));
    }

    /**
     * @param array<array-key, SaleOutcome> $outcomes
     */
    private static function countOf(SaleOutcome $outcome, array $outcomes): int
    {
        return \count(array_filter($outcomes, static fn (SaleOutcome $each): bool => $each === $outcome));
    }

    /**
     * @param array<array-key, ExternalSale> $sales
     * @param array<array-key, SaleOutcome>  $outcomes
     *
     * @return list<string>
     */
    private static function datesWithoutEvent(array $sales, array $outcomes): array
    {
        $dates = [];
        foreach (array_keys($outcomes, SaleOutcome::WithoutEvent, true) as $id) {
            $dates[BusinessTime::day($sales[$id]->placedAt)] = true;
        }
        $dates = array_map(strval(...), array_keys($dates));
        sort($dates);

        return $dates;
    }
}
