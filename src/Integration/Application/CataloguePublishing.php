<?php

declare(strict_types=1);

namespace App\Integration\Application;

interface CataloguePublishing extends SalesConnector
{
    /**
     * @param list<StockedProduct> $products
     * @param list<UpcomingEvent>  $events
     */
    public function publishCatalogue(Credentials $credentials, array $products, array $events): CatalogueChanges;
}
