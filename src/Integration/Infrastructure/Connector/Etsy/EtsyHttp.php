<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

use App\Integration\Application\Exception\MissingPermission;
use App\Integration\Application\Exception\ServiceNotConnected;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Shared\Infrastructure\Http\Json;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class EtsyHttp
{
    public const string HOST = 'api.etsy.com';
    private const int PAGE_SIZE = 100;
    private const int MAX_ATTEMPTS = 4;
    private const int MAX_WAIT_SECONDS = 10;

    public function __construct(
        #[Target('etsy.client')]
        private HttpClientInterface $client,
        private ClockInterface $clock,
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
        for ($attempt = 1;; ++$attempt) {
            try {
                return Json::object($this->client->request($method, $url, ['auth_bearer' => $accessToken, 'headers' => ['x-api-key' => self::apiKey($app)]] + $options)->toArray());
            } catch (ClientExceptionInterface $exception) {
                $response = $exception->getResponse();
                if (Response::HTTP_TOO_MANY_REQUESTS === $response->getStatusCode() && $attempt < self::MAX_ATTEMPTS) {
                    $this->clock->sleep($this->delay($response));
                    continue;
                }

                return $this->refused($response->getStatusCode(), $emptyWhenMissing);
            } catch (ExceptionInterface) {
                throw new ServiceUnreachable('Etsy', self::HOST);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function refused(int $status, bool $emptyWhenMissing): array
    {
        if ($emptyWhenMissing && Response::HTTP_NOT_FOUND === $status) {
            return [];
        }

        throw match ($status) {
            Response::HTTP_UNAUTHORIZED => new ServiceNotConnected('Etsy'),
            Response::HTTP_FORBIDDEN => new MissingPermission('Etsy'),
            default => new ServiceUnreachable('Etsy', self::HOST.' HTTP '.$status),
        };
    }

    private function delay(ResponseInterface $response): int
    {
        return max(1, min(self::MAX_WAIT_SECONDS, (int) ($response->getHeaders(false)['retry-after'][0] ?? 1)));
    }
}
