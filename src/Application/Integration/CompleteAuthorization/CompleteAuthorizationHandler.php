<?php

declare(strict_types=1);

namespace App\Application\Integration\CompleteAuthorization;

use App\Application\Integration\AddedConnection;
use App\Application\Integration\AuthorizingConnector;
use App\Application\Integration\Connectors;
use App\Application\Integration\ServiceCredentials;
use App\Application\Integration\ServiceTokens;
use App\Application\Transaction;

final readonly class CompleteAuthorizationHandler
{
    public function __construct(
        private Connectors $connectors,
        private AddedConnection $addedConnections,
        private ServiceCredentials $credentials,
        private ServiceTokens $tokens,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $service, string $code, string $codeVerifier, string $redirectUri): string
    {
        $connector = $this->connectors->capable($service, AuthorizingConnector::class);
        $connection = $this->addedConnections->of($connector);

        $authorization = $connector->authorize($this->credentials->configured($connection), $code, $codeVerifier, $redirectUri);
        $this->tokens->keep($connection, $authorization->tokens);
        $connection->authorize($authorization->accountId, $authorization->accountName, $authorization->tokens->expiresAt);
        $this->transaction->commit();

        return $authorization->accountName;
    }
}
