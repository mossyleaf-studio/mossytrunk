<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

final readonly class EtsyListingsApi implements EtsyListingsGateway
{
    public function __construct(private EtsyHttp $http)
    {
    }

    public function activeListings(EtsyApp $app, string $accessToken, string $shopId): iterable
    {
        return $this->listings($app, $accessToken, $shopId, 'Inventory');
    }

    public function describedListings(EtsyApp $app, string $accessToken, string $shopId): iterable
    {
        return $this->listings($app, $accessToken, $shopId, 'Inventory,Translations');
    }

    public function inventory(EtsyApp $app, string $accessToken, string $listingId): array
    {
        return $this->http->get($app, $accessToken, \sprintf('/v3/application/listings/%s/inventory', rawurlencode($listingId)));
    }

    public function updateInventory(EtsyApp $app, string $accessToken, string $listingId, array $inventory): void
    {
        $this->http->call($app, $accessToken, 'PUT', \sprintf('/v3/application/listings/%s/inventory', rawurlencode($listingId)), ['json' => $inventory]);
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function listings(EtsyApp $app, string $accessToken, string $shopId, string $includes): iterable
    {
        return $this->http->pages($app, $accessToken, \sprintf('/v3/application/shops/%s/listings', rawurlencode($shopId)), ['state' => 'active', 'includes' => $includes]);
    }
}
