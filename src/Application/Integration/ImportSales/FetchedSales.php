<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ExternalSale;
use App\Application\Integration\ServiceDescription;
use App\Domain\Integration\ServiceConnection;

final readonly class FetchedSales
{
    /**
     * @param array<string, ExternalSale> $sales
     * @param array<string, ExternalSale> $toImport
     */
    public function __construct(
        public ServiceDescription $description,
        public ServiceConnection $connection,
        public array $sales,
        public array $toImport,
        public int $alreadyImported,
        public int $feesUpdated,
        public int $cancelled,
    ) {
    }
}
