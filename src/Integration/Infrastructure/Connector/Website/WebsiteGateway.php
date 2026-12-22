<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Website;

use App\Integration\Application\CatalogueChanges;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\StockedProduct;
use App\Integration\Application\UnreadableSale;

interface WebsiteGateway
{
    /**
     * @return iterable<ExternalSale|UnreadableSale>
     */
    public function paidOrders(WebsiteAccess $access): iterable;

    /**
     * @param list<StockedProduct> $products
     * @param list<string>         $leftOut
     */
    public function replaceCatalogue(WebsiteAccess $access, array $products, array $leftOut): CatalogueChanges;
}
