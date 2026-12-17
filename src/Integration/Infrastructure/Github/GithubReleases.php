<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Github;

use App\Integration\Application\Changelog\PublishedReleases;
use App\Integration\Application\Changelog\Release;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class GithubReleases implements PublishedReleases
{
    private const string URL = 'https://api.github.com/repos/mossyleaf-studio/mossytrunk/releases?per_page=30';
    private const string CACHE_KEY = 'github.releases';
    private const int TTL = 3600;

    public function __construct(
        private HttpClientInterface $client,
        private GithubReleasePayload $payload,
        private CacheInterface $cache,
    ) {
    }

    public function latest(): ?array
    {
        try {
            return $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
                $item->expiresAfter(self::TTL);

                return $this->fetch();
            });
        } catch (ExceptionInterface|\UnexpectedValueException) {
            return null;
        }
    }

    /**
     * @return list<Release>
     */
    private function fetch(): array
    {
        $response = $this->client->request('GET', self::URL, [
            'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'mossytrunk'],
            'max_redirects' => 0,
            'timeout' => 10,
            'max_duration' => 20,
        ]);
        if (200 !== $response->getStatusCode()) {
            throw new \UnexpectedValueException('releases unavailable');
        }

        return $this->payload->releases($response->toArray());
    }
}
