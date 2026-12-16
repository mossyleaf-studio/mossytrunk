<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ConnectionSession;
use App\Application\Integration\ExternalSale;
use App\Application\Integration\SalesConnector;
use App\Domain\Integration\ServiceConnection;

final readonly class SalesReader
{
    public function __construct(
        private ConnectionSession $session,
        private ImportWindow $window,
    ) {
    }

    /**
     * @return array<string, ExternalSale>
     */
    public function recent(SalesConnector $connector, ServiceConnection $connection): array
    {
        $sales = [];
        foreach ($connector->sales($this->session->credentials($connection), $this->window->since($connection)) as $sale) {
            $sales[$sale->id] ??= $sale;
        }
        uasort($sales, static fn (ExternalSale $a, ExternalSale $b): int => $a->placedAt <=> $b->placedAt);

        return $sales;
    }
}
