<?php

declare(strict_types=1);

namespace App\Integration\Application;

use Symfony\Component\Uid\Ulid;

interface StockedCatalogue
{
    /**
     * @return list<StockedProduct>
     */
    public function pricedOn(?Ulid $channelId): array;
}
