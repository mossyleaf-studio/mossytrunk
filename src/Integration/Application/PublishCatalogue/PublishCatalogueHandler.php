<?php

declare(strict_types=1);

namespace App\Integration\Application\PublishCatalogue;

use App\Integration\Application\CataloguePublishing;
use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\Connectors;
use App\Integration\Application\Exception\EmptyCatalogue;
use App\Integration\Application\StockedCatalogue;
use App\Sales\Domain\SalesChannelRepository;

final readonly class PublishCatalogueHandler
{
    public function __construct(
        private Connectors $connectors,
        private ConnectionOpening $opening,
        private SalesChannelRepository $channels,
        private StockedCatalogue $catalogue,
    ) {
    }

    /**
     * @param list<string> $leftOut
     */
    public function __invoke(string $service, array $leftOut): PublishedCatalogue
    {
        $connector = $this->connectors->capable($service, CataloguePublishing::class);
        $label = $connector->describe()->label;
        $credentials = $this->opening->of($connector)->credentials;

        $products = $this->catalogue->pricedOn($this->channels->linkedTo($service)?->id());
        if ([] === $products) {
            throw new EmptyCatalogue($label);
        }
        $changes = $connector->publishCatalogue($credentials, $products, $leftOut);

        return new PublishedCatalogue($label, \count($products), $changes->created, $changes->updated, $changes->retired);
    }
}
