<?php

declare(strict_types=1);

namespace App\Integration\Application;

final readonly class Tokens
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
