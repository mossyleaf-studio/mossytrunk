<?php

declare(strict_types=1);

namespace App\Integration\Application\ConfigureConnection;

use App\Integration\Application\AuthorizingConnector;
use App\Integration\Application\Connectors;
use App\Integration\Application\ServiceTokens;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Shared\Application\Transaction;

final readonly class UpdateConnectionHandler
{
    public function __construct(
        private Connectors $connectors,
        private ServiceConnectionRepository $connections,
        private ConnectionCredentials $credentials,
        private ServiceTokens $tokens,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ConnectionSettings $settings): void
    {
        $connector = $this->connectors->get($settings->service);
        $description = $connector->describe();
        $connection = $this->connections->get($settings->service);

        $changed = $this->credentials->write($connection, $description, $settings->fields);
        if ($changed && $connector instanceof AuthorizingConnector) {
            $this->tokens->disconnect($connection);
        }
        $connection->choose($settings->salesContext ?? $connection->salesContext(), $settings->unknownItems ?? $connection->unknownItems());
        $this->transaction->saveChanges();
    }
}
