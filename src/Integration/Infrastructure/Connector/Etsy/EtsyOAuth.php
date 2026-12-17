<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Application\Tokens;
use App\Shared\Infrastructure\Http\Json;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class EtsyOAuth implements EtsyOAuthGateway
{
    private const string SCOPES = 'transactions_r shops_r listings_r listings_w';

    public function __construct(
        #[Target('etsy.client')]
        private HttpClientInterface $client,
        private ClockInterface $clock,
    ) {
    }

    public function authorizationUrl(EtsyApp $app, string $redirectUri, string $state, string $codeChallenge): string
    {
        return 'https://www.etsy.com/oauth/connect?'.http_build_query([
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'scope' => self::SCOPES,
            'client_id' => $app->keystring,
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ], '', '&', \PHP_QUERY_RFC3986);
    }

    public function exchangeCode(EtsyApp $app, string $code, string $codeVerifier, string $redirectUri): Tokens
    {
        return $this->tokens($app, ['grant_type' => 'authorization_code', 'client_id' => $app->keystring, 'redirect_uri' => $redirectUri, 'code' => $code, 'code_verifier' => $codeVerifier]);
    }

    public function refresh(EtsyApp $app, string $refreshToken): Tokens
    {
        return $this->tokens($app, ['grant_type' => 'refresh_token', 'client_id' => $app->keystring, 'refresh_token' => $refreshToken]);
    }

    /**
     * @param array<string, string> $form
     */
    private function tokens(EtsyApp $app, array $form): Tokens
    {
        try {
            $payload = Json::object($this->client->request('POST', '/v3/public/oauth/token', ['body' => $form, 'headers' => ['x-api-key' => EtsyHttp::apiKey($app)]])->toArray());
        } catch (ExceptionInterface) {
            throw new ServiceUnreachable('Etsy', EtsyHttp::HOST);
        }

        $accessToken = Json::string($payload['access_token'] ?? '');
        if ('' === $accessToken) {
            throw new ServiceUnreachable('Etsy', EtsyHttp::HOST);
        }

        return new Tokens(
            $accessToken,
            Json::string($payload['refresh_token'] ?? ''),
            $this->clock->now()->modify(\sprintf('+%d seconds', (int) Json::number($payload['expires_in'] ?? 3600))),
        );
    }
}
