<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Application\Exception\ServiceNotConnected;
use App\Integration\Domain\ServiceConnection;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Shared\Application\AtomicChange;
use Psr\Clock\ClockInterface;

final readonly class TokenRotation
{
    public function __construct(
        private ServiceTokens $tokens,
        private ClockInterface $clock,
        private AtomicChange $atomically,
        private ServiceConnectionRepository $connections,
    ) {
    }

    public function authorize(AuthorizingConnector $connector, ServiceConnection $connection, Credentials $configured): Credentials
    {
        $stored = $this->stored($connector, $connection);
        if ($this->isFresh($stored)) {
            return $this->credentials($configured, $connection, $stored);
        }

        return $this->atomically->apply(function () use ($connector, $connection, $configured): Credentials {
            $this->tokens->reload($connection);
            $connection->renewToken($this->connections->storedTokenExpiry($connection) ?? throw new ServiceNotConnected($connector->describe()->label));
            $stored = $this->stored($connector, $connection);
            if (!$this->isFresh($stored)) {
                $stored = $connector->refresh($this->credentials($configured, $connection, $stored));
                $this->tokens->keep($connection, $stored);
                $connection->renewToken($stored->expiresAt);
            }

            return $this->credentials($configured, $connection, $stored);
        });
    }

    private function stored(AuthorizingConnector $connector, ServiceConnection $connection): Tokens
    {
        return $this->tokens->stored($connection) ?? throw new ServiceNotConnected($connector->describe()->label);
    }

    private function isFresh(Tokens $tokens): bool
    {
        return $tokens->expiresAt > $this->clock->now()->modify('+1 minute');
    }

    private function credentials(Credentials $configured, ServiceConnection $connection, Tokens $tokens): Credentials
    {
        return new Credentials($configured->values, $tokens->accessToken, $tokens->refreshToken, $connection->accountId());
    }
}
