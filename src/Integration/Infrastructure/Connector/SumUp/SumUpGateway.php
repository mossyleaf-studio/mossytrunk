<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\SumUp;

use App\Integration\Application\ExternalSale;
use App\Integration\Application\UnreadableSale;

interface SumUpGateway
{
    /**
     * @return iterable<ExternalSale|UnreadableSale>
     */
    public function successfulPayments(SumUpCredentials $credentials, ?\DateTimeImmutable $since): iterable;
}
