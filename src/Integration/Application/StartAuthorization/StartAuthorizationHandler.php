<?php

declare(strict_types=1);

namespace App\Integration\Application\StartAuthorization;

use App\Integration\Application\AddedConnection;
use App\Integration\Application\AuthorizingConnector;
use App\Integration\Application\Connectors;
use App\Integration\Application\ServiceCredentials;

final readonly class StartAuthorizationHandler
{
    public function __construct(
        private Connectors $connectors,
        private AddedConnection $addedConnections,
        private ServiceCredentials $credentials,
    ) {
    }

    public function __invoke(string $service, string $redirectUri, string $state, string $codeChallenge): string
    {
        $connector = $this->connectors->capable($service, AuthorizingConnector::class);
        $connection = $this->addedConnections->of($connector);

        return $connector->authorizationUrl($this->credentials->configured($connection), $redirectUri, $state, $codeChallenge);
    }
}
