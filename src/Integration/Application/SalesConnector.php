<?php

declare(strict_types=1);

namespace App\Integration\Application;

interface SalesConnector
{
    public function describe(): ServiceDescription;

    /**
     * @return iterable<ExternalSale|UnreadableSale>
     */
    public function sales(Credentials $credentials, ?\DateTimeImmutable $since): iterable;
}
