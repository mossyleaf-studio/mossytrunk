<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\SumUp;

use App\Integration\Application\ExternalSale;

interface SumUpGateway
{
    /**
     * @return iterable<ExternalSale>
     */
    public function successfulPayments(SumUpCredentials $credentials, ?\DateTimeImmutable $since): iterable;
}
