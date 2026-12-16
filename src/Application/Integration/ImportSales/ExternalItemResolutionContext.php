<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\LinePrices;
use Symfony\Component\Uid\Ulid;

final readonly class ExternalItemResolutionContext
{
    public function __construct(
        public ImportedCatalogue $catalogue,
        public LinePrices $linePrices,
        public ?Ulid $channelId,
        public ?\DateTimeImmutable $soldAt,
    ) {
    }

    public function at(?\DateTimeImmutable $soldAt): self
    {
        return new self($this->catalogue, $this->linePrices, $this->channelId, $soldAt);
    }
}
