<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportCatalogue;

use App\Integration\Application\ExternalLine;
use App\Integration\Application\ImportSales\ExternalItemResolution;
use App\Integration\Application\ImportSales\ImportedCatalogues;
use App\Integration\Application\ServiceDescription;
use App\Integration\Domain\ServiceConnection;

final readonly class CatalogueLinker
{
    public function __construct(
        private ExternalItemResolution $resolution,
        private ImportedCatalogues $catalogues,
    ) {
    }

    /**
     * @param iterable<ExternalLine> $lines
     */
    public function link(ServiceConnection $connection, ServiceDescription $description, iterable $lines): CatalogueImportReport
    {
        $catalogue = $this->catalogues->create();
        $resolver = $this->resolution->resolver($catalogue, $connection, $description->linePrices);
        $read = $linked = 0;
        foreach ($lines as $line) {
            ++$read;
            if (null !== $resolver->resolve($line)) {
                ++$linked;
            }
        }

        return new CatalogueImportReport($description->key, $description->label, $read, $linked, $catalogue->growth->createdCount(), $resolver->memory->itemsToLink());
    }
}
