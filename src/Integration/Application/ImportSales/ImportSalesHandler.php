<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\OpenedConnection;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\IsolatedChange;

final readonly class ImportSalesHandler
{
    public function __construct(
        private ConnectionOpening $opening,
        private ServiceSales $serviceSales,
        private ImportRuns $runs,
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
        $outcomes = new ImportOutcomes($fetched->sales, array_map(fn (ExternalSale $sale): SaleOutcome => $run->attempt($sale, $attempts), $fetched->toImport), $attempts->refused());
        $run->current()->connection->waitFrom($outcomes->oldestWaiting());

        return $outcomes->report($fetched, $run->growth(), $run->current()->resolver);
    }
}
