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

    public function of(OpenedConnection $opened): FetchedSales
    {
        $service = $opened->connection->service();
        $sales = $this->sales->recent($opened);
        $alreadyImported = array_flip($this->orders->importedExternalIds($service, array_map(strval(...), array_keys($sales))));

        return new FetchedSales(
            $opened->connector->describe(),
            $opened->connection,
            $sales,
            array_diff_key($sales, $alreadyImported),
            \count($alreadyImported),
            $this->saleFees->settleImported($service, $sales),
            $this->cancellations->cancelImported($service, $sales),
        );
    }
}
