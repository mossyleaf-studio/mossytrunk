<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\LinePrices;
use App\Domain\Sales\SalesChannel;

final readonly class ExternalItemResolutionContext
{
    public function __construct(
        public ImportedCatalogue $catalogue,
        public LinePrices $linePrices,
        public ?SalesChannel $channel,
        public ?\DateTimeImmutable $soldAt,
    ) {
    }
}
