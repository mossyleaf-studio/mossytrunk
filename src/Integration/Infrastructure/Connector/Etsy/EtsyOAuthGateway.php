<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

use App\Integration\Application\Tokens;

interface EtsyOAuthGateway
{
    public function authorizationUrl(EtsyApp $app, string $redirectUri, string $state, string $codeChallenge): string;

    public function exchangeCode(EtsyApp $app, string $code, string $codeVerifier, string $redirectUri): Tokens;

    public function refresh(EtsyApp $app, string $refreshToken): Tokens;
}
