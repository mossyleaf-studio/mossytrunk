<?php

declare(strict_types=1);

namespace App\Application\Integration;

use App\Domain\Integration\ServiceConnection;

final readonly class OpenedConnection
{
    public function __construct(
        public SalesConnector $connector,
        public ServiceConnection $connection,
        public Credentials $credentials,
    ) {
    }
}
