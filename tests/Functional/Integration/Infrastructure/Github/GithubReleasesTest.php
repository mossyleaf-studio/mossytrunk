<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Github;

use App\Integration\Infrastructure\Github\GithubReleasePayload;
use App\Integration\Infrastructure\Github\GithubReleases;
use App\Tests\Support\Json;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class GithubReleasesTest extends TestCase
{
    private const array RELEASE = ['tag_name' => 'v2030.01.15.0900', 'published_at' => '2030-01-15T09:00:00Z', 'body' => '### Features'];

    public function testTheReleasesAreReadOnceAndKeptInTheCache(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, Json::at($options, 'normalized_headers', 'user-agent', 0), Json::at($options, 'normalized_headers', 'accept', 0)];

            return new JsonMockResponse([self::RELEASE]);
        });
        $gateway = self::gateway($client);

        $first = $gateway->latest();
        $second = $gateway->latest();

        self::assertSame([['GET', 'https://api.github.com/repos/mossyleaf-studio/mossytrunk/releases?per_page=30', 'User-Agent: mossytrunk', 'Accept: application/vnd.github+json']], $requests);
        self::assertEquals($first, $second);
        self::assertSame(['v2030.01.15.0900', '2030-01-15T09:00:00Z', '### Features'], [$first[0]->tag ?? null, $first[0]->publishedAt ?? null, $first[0]->body ?? null]);
    }

    public function testAnErrorStatusIsUnavailableAndNotCached(): void
    {
        $answers = [new MockResponse('rate limited secret', ['http_code' => 403]), new JsonMockResponse([self::RELEASE])];
        $gateway = self::gateway(new MockHttpClient(static function () use (&$answers): MockResponse {
            return array_shift($answers) ?? new MockResponse('', ['http_code' => 500]);
        }));

        $failed = $gateway->latest();
        $retried = $gateway->latest();

        self::assertNull($failed);
        self::assertCount(1, $retried ?? []);
    }

    public function testATransportFailureIsUnavailable(): void
    {
        $gateway = self::gateway(new MockHttpClient(static fn (): MockResponse => throw new TransportException('down')));

        self::assertNull($gateway->latest());
    }

    public function testAnUnreadableBodyIsUnavailable(): void
    {
        $gateway = self::gateway(new MockHttpClient(new MockResponse('<html>', ['http_code' => 200])));

        self::assertNull($gateway->latest());
    }

    private static function gateway(HttpClientInterface $client): GithubReleases
    {
        return new GithubReleases($client, new GithubReleasePayload(), new ArrayAdapter());
    }
}
