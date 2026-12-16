<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Application\Exception\ServiceNotConfigured;
use App\Integration\Application\Exception\ServiceNotConnected;
use App\Integration\Domain\ServiceConnection;
use Psr\Clock\ClockInterface;

final readonly class ServiceCredentials
{
    public function __construct(
        private Connectors $connectors,
        private ConnectionSecrets $secrets,
        private ServiceTokens $tokens,
        private ClockInterface $clock,
    ) {
    }

    public function configured(ServiceConnection $connection): Credentials
    {
        $description = $this->connectors->get($connection->service())->describe();
        $values = $connection->settings();
        foreach ($description->secretFields() as $field) {
            $secret = $this->secrets->reveal($connection, $field->name);
            if (null !== $secret) {
                $values[$field->name] = $secret;
            }
        }
        foreach ($description->fields as $field) {
            if ($field->isMissing($values[$field->name] ?? '', false)) {
                throw new ServiceNotConfigured($description->label);
            }
        }

        return new Credentials($values, accountId: $connection->accountId());
    }

    public function authorized(ServiceConnection $connection): Credentials
    {
        $connector = $this->connectors->get($connection->service());
        $credentials = $this->configured($connection);
        if (!$connector instanceof AuthorizingConnector) {
            return $credentials;
        }

        $tokens = $this->tokens->stored($connection) ?? throw new ServiceNotConnected($connector->describe()->label);
        $authorized = new Credentials($credentials->values, $tokens->accessToken, $tokens->refreshToken, $connection->accountId());
        if ($tokens->expiresAt > $this->clock->now()->modify('+1 minute')) {
            return $authorized;
        }

        $renewed = $connector->refresh($authorized);
        $this->tokens->keep($connection, $renewed);
        $connection->renewToken($renewed->expiresAt);

        return new Credentials($credentials->values, $renewed->accessToken, $renewed->refreshToken, $connection->accountId());
    }
}
