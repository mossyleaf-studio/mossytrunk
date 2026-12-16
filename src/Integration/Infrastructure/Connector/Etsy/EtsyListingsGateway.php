<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

interface EtsyListingsGateway
{
    /**
     * @return iterable<array<string, mixed>>
     */
    public function activeListings(EtsyApp $app, string $accessToken, string $shopId): iterable;

    /**
     * @return iterable<array<string, mixed>>
     */
    public function describedListings(EtsyApp $app, string $accessToken, string $shopId): iterable;

    /**
     * @return array<string, mixed>
     */
    public function inventory(EtsyApp $app, string $accessToken, string $listingId): array;

    /**
     * @param array<string, mixed> $inventory
     */
    public function updateInventory(EtsyApp $app, string $accessToken, string $listingId, array $inventory): void;
}
