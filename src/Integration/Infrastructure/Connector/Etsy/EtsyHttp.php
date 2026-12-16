<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

use App\Integration\Application\Exception\MissingPermission;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Shared\Infrastructure\Http\Json;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class EtsyHttp
{
    public const string HOST = 'api.etsy.com';
    private const int PAGE_SIZE = 100;

    public function __construct(
        #[Target('etsy.client')]
        private HttpClientInterface $client,
    ) {
    }

    public static function apiKey(EtsyApp $app): string
    {
        return $app->keystring.':'.$app->sharedSecret;
    }

    /**
     * @param array<string, int|string> $query
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function pages(EtsyApp $app, string $accessToken, string $path, array $query): \Generator
    {
        for ($offset = 0;; $offset += self::PAGE_SIZE) {
            $results = Json::objects($this->get($app, $accessToken, $path.'?'.http_build_query($query + ['limit' => self::PAGE_SIZE, 'offset' => $offset]))['results'] ?? []);
            yield from $results;
            if (\count($results) < self::PAGE_SIZE) {
                return;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function get(EtsyApp $app, string $accessToken, string $url, bool $emptyWhenMissing = false): array
    {
        return $this->call($app, $accessToken, 'GET', $url, emptyWhenMissing: $emptyWhenMissing);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function call(EtsyApp $app, string $accessToken, string $method, string $url, array $options = [], bool $emptyWhenMissing = false): array
    {
        try {
            return Json::object($this->client->request($method, $url, ['auth_bearer' => $accessToken, 'headers' => ['x-api-key' => self::apiKey($app)]] + $options)->toArray());
        } catch (ClientExceptionInterface $exception) {
            $status = $exception->getResponse()->getStatusCode();
            if (Response::HTTP_FORBIDDEN === $status) {
                throw new MissingPermission('Etsy');
            }
            if ($emptyWhenMissing && Response::HTTP_NOT_FOUND === $status) {
                return [];
            }
            throw new ServiceUnreachable('Etsy', self::HOST.' HTTP '.$status);
        } catch (ExceptionInterface) {
            throw new ServiceUnreachable('Etsy', self::HOST);
        }
    }
}
