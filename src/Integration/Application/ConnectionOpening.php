<?php

declare(strict_types=1);

namespace App\Integration\Application;

final readonly class ConnectionOpening
{
    public function __construct(
        private Connectors $connectors,
        private AddedConnection $addedConnections,
        private ServiceCredentials $credentials,
    ) {
    }

    public function ofService(string $service): OpenedConnection
    {
        return $this->of($this->connectors->get($service));
    }

    public function of(SalesConnector $connector): OpenedConnection
    {
        $connection = $this->addedConnections->of($connector);

        return new OpenedConnection($connector, $connection, $this->credentials->authorized($connection));
    }
}
