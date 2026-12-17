<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Domain\ServiceConnection;

final readonly class ServiceTokens
{
    private const string ACCESS_TOKEN = 'access_token';
    private const string REFRESH_TOKEN = 'refresh_token';

    public function __construct(
        private Connectors $connectors,
        private ConnectionSecrets $secrets,
    ) {
    }

    public function stored(ServiceConnection $connection): ?Tokens
    {
        $access = $this->secrets->reveal($connection, self::ACCESS_TOKEN);
        $refresh = $this->secrets->reveal($connection, self::REFRESH_TOKEN);
        $expiresAt = $connection->tokenExpiresAt();
        if (null === $access || null === $refresh || null === $expiresAt || !$connection->isAuthorized()) {
            return null;
        }

        return new Tokens($access, $refresh, $expiresAt);
    }

    public function reload(ServiceConnection $connection): void
    {
        $this->secrets->reload($connection, self::ACCESS_TOKEN);
        $this->secrets->reload($connection, self::REFRESH_TOKEN);
    }

    public function keep(ServiceConnection $connection, Tokens $tokens): void
    {
        $this->secrets->keep($connection, self::ACCESS_TOKEN, $tokens->accessToken);
        $this->secrets->keep($connection, self::REFRESH_TOKEN, $tokens->refreshToken);
    }

    public function disconnect(ServiceConnection $connection): void
    {
        $this->secrets->forget($connection, self::ACCESS_TOKEN);
        $this->secrets->forget($connection, self::REFRESH_TOKEN);
        $connection->revoke();
    }

    public function forget(ServiceConnection $connection): void
    {
        $this->disconnect($connection);
        foreach ($this->connectors->get($connection->service())->describe()->secretFields() as $field) {
            $this->secrets->forget($connection, $field->name);
        }
    }
}
