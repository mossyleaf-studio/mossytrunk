<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Website;

use App\Integration\Application\CatalogueChanges;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\StockedProduct;

interface WebsiteGateway
{
    /**
     * @return iterable<ExternalSale>
     */
    public function paidOrders(WebsiteAccess $access): iterable;

    /**
     * @param list<StockedProduct> $products
     */
    public function replaceCatalogue(WebsiteAccess $access, array $products): CatalogueChanges;
}
