<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

interface EtsyShopGateway
{
    public function shop(EtsyApp $app, string $accessToken): EtsyShop;

    public function paidReceipts(EtsyApp $app, string $accessToken, string $shopId, ?\DateTimeImmutable $since): EtsyReceipts;
}
