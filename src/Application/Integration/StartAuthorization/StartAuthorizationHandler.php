<?php

declare(strict_types=1);

namespace App\Application\Integration\StartAuthorization;

use App\Application\Integration\AddedConnection;
use App\Application\Integration\AuthorizingConnector;
use App\Application\Integration\Connectors;
use App\Application\Integration\ServiceCredentials;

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
