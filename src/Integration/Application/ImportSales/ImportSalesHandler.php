<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\OpenedConnection;
use App\Order\Domain\OrderedItem;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\IsolatedChange;

final readonly class ImportSalesHandler
{
    public function __construct(
        private ConnectionOpening $opening,
        private ServiceSales $serviceSales,
        private ImportRuns $runs,
        private ImportedOrderPlacement $placement,
        private AtomicChange $atomically,
        private IsolatedChange $isolated,
    ) {
    }

    public function __invoke(string $service): ImportReport
    {
        $opened = $this->opening->ofService($service);
        $sales = $this->serviceSales->read($opened);

        return $this->atomically->apply(fn (): ImportReport => $this->import($opened, $sales));
    }

    private function import(OpenedConnection $opened, ReadSales $read): ImportReport
    {
        $attempts = new SaleAttempts($this->isolated);
        $fetched = $this->serviceSales->settle($opened, $read, $attempts);
        $run = $this->runs->start($fetched, $opened->connector);
        $outcomes = new ImportOutcomes($fetched->sales, array_map(fn (ExternalSale $sale): SaleOutcome => $this->attemptSale($sale, $run, $attempts), $fetched->toImport), $attempts->refused());
        $run->current()->connection->waitFrom($outcomes->oldestWaiting());

        return $outcomes->report($fetched, $run->growth(), $run->current()->resolver);
    }

    private function attemptSale(ExternalSale $sale, ImportRun $run, SaleAttempts $attempts): SaleOutcome
    {
        $import = $run->current();
        $outcome = SaleOutcome::Refused;
        $accepted = $attempts->attempt([$sale], function () use ($sale, $import, &$outcome): void {
            $outcome = $this->importSale($sale, $import);
        });
        if ($accepted) {
            $run->keep();
        } else {
            $run->discard();
        }

        return $outcome;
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
