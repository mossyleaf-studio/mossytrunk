<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Domain\ServiceConnection;

final readonly class OpenedConnection
{
    public function __construct(
        public SalesConnector $connector,
        public ServiceConnection $connection,
        public Credentials $credentials,
    ) {
    }
}
