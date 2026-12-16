<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\AddedConnection;
use App\Application\Integration\Connectors;
use App\Domain\Order\OrderRepository;

final readonly class ServiceSales
{
    public function __construct(
        private Connectors $connectors,
        private AddedConnection $addedConnections,
        private SalesReader $sales,
        private OrderRepository $orders,
        private SaleFees $saleFees,
        private SaleCancellations $cancellations,
    ) {
    }

    public function of(string $service): FetchedSales
    {
        $connector = $this->connectors->get($service);
        $connection = $this->addedConnections->of($connector);

        $sales = $this->sales->recent($connector, $connection);
        $alreadyImported = array_flip($this->orders->importedExternalIds($service, array_map(strval(...), array_keys($sales))));

        return new FetchedSales(
            $connector->describe(),
            $connection,
            $sales,
            array_diff_key($sales, $alreadyImported),
            \count($alreadyImported),
            $this->saleFees->settleImported($service, $sales),
            $this->cancellations->cancelImported($service, $sales),
        );
    }
}
