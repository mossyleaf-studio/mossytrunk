<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\AddedConnection;
use App\Integration\Application\OpenedConnection;
use App\Order\Domain\ImportedOrders;

final readonly class ServiceSales
{
    public function __construct(
        private SalesReader $sales,
        private ImportedOrders $orders,
        private SaleFees $saleFees,
        private SaleCancellations $cancellations,
        private AddedConnection $addedConnections,
    ) {
    }

    public function read(OpenedConnection $opened): ReadSales
    {
        return $this->sales->recent($opened);
    }

    public function settle(OpenedConnection $opened, ReadSales $read, SaleAttempts $attempts): FetchedSales
    {
        $sales = $read->sales;
        $service = $opened->connection->service();
        $alreadyImported = array_flip($this->orders->importedExternalIds($service, array_map(strval(...), array_keys($sales))));
        $unreadable = $read->unreadableReferences();

        $feesUpdated = $this->saleFees->settleImported($service, $sales, $attempts);
        $cancelled = $this->cancellations->cancelImported($service, $sales, $attempts);

        return new FetchedSales(
            $opened->connector->describe(),
            $this->addedConnections->of($opened->connector),
            $sales,
            array_diff_key($sales, $alreadyImported),
            \count($alreadyImported),
            $feesUpdated,
            $cancelled,
            \count($read->unreadable),
            $unreadable,
            array_values(array_diff($unreadable, $this->orders->importedExternalIds($service, $unreadable))),
        );
    }
}
