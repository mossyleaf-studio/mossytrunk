<?php

declare(strict_types=1);

namespace App\Integration\Application;

interface CancellationAtSource extends SalesConnector
{
    public function ordersAdminUrl(Credentials $credentials): string;
}
