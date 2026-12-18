<?php

declare(strict_types=1);

namespace App\Integration\Application\CompleteAuthorization;

use App\Integration\Application\AddedConnection;
use App\Integration\Application\AuthorizingConnector;
use App\Integration\Application\Connectors;
use App\Integration\Application\ServiceCredentials;
use App\Integration\Application\ServiceTokens;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\Transaction;

final readonly class CompleteAuthorizationHandler
{
    public function __construct(
        private Connectors $connectors,
        private AddedConnection $addedConnections,
        private ServiceCredentials $credentials,
        private ServiceTokens $tokens,
        private AtomicChange $atomically,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $service, string $code, string $codeVerifier, string $redirectUri): string
    {
        $connector = $this->connectors->capable($service, AuthorizingConnector::class);
        $connection = $this->addedConnections->of($connector);

        $authorization = $connector->authorize($this->credentials->configured($connection), $code, $codeVerifier, $redirectUri);
        $this->atomically->apply(function () use ($connection, $authorization): void {
            $this->tokens->keep($connection, $authorization->tokens);
            $connection->authorize($authorization->accountId, $authorization->accountName, $authorization->tokens->expiresAt);
            $this->transaction->saveChanges();
        });

        return $authorization->accountName;
    }
}
