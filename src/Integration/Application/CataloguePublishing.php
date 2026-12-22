<?php

declare(strict_types=1);

namespace App\Integration\Application;

interface CataloguePublishing extends SalesConnector
{
    /**
     * @param list<StockedProduct> $products
     * @param list<string>         $leftOut
     */
    public function publishCatalogue(Credentials $credentials, array $products, array $leftOut): CatalogueChanges;
}
