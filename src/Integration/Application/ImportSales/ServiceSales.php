<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\OpenedConnection;
use App\Order\Domain\ImportedOrders;

final readonly class ServiceSales
{
    public function __construct(
        private SalesReader $sales,
        private ImportedOrders $orders,
        private SaleFees $saleFees,
        private SaleCancellations $cancellations,
    ) {
    }

    public function read(OpenedConnection $opened): ReadSales
    {
        return $this->sales->recent($opened);
    }

    public function settle(OpenedConnection $opened, ReadSales $read): FetchedSales
    {
        $sales = $read->sales;
        $service = $opened->connection->service();
        $alreadyImported = array_flip($this->orders->importedExternalIds($service, array_map(strval(...), array_keys($sales))));
        $unreadable = $read->unreadableReferences();

        return new FetchedSales(
            $opened->connector->describe(),
            $opened->connection,
            $sales,
            array_diff_key($sales, $alreadyImported),
            \count($alreadyImported),
            $this->saleFees->settleImported($service, $sales),
            $this->cancellations->cancelImported($service, $sales),
            \count($read->unreadable),
            $unreadable,
            array_values(array_diff($unreadable, $this->orders->importedExternalIds($service, $unreadable))),
        );
    }
}
