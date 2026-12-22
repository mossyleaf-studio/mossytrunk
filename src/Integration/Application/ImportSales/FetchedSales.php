<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Integration\Application\ServiceDescription;
use App\Integration\Domain\ServiceConnection;

final readonly class FetchedSales
{
    /**
     * @param array<string, ExternalSale> $sales
     * @param array<string, ExternalSale> $toImport
     * @param list<string>                $unreadableReferences
     * @param list<string>                $unreadableNotImported
     */
    public function __construct(
        public ServiceDescription $description,
        public ServiceConnection $connection,
        public array $sales,
        public array $toImport,
        public int $alreadyImported,
        public int $feesUpdated,
        public int $cancelled,
        public int $unreadable = 0,
        public array $unreadableReferences = [],
        public array $unreadableNotImported = [],
    ) {
    }
}
