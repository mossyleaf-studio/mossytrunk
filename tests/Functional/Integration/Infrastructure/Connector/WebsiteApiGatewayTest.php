<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Application\CatalogueChanges;
use App\Integration\Application\Exception\AccessRefused;
use App\Integration\Application\Exception\CatalogueRefused;
use App\Integration\Application\Exception\IntegrationDisabled;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\StockedItem;
use App\Integration\Application\StockedProduct;
use App\Integration\Application\UnreadableSale;
use App\Integration\Infrastructure\Connector\Website\WebsiteAccess;
use App\Integration\Infrastructure\Connector\Website\WebsiteApiGateway;
use App\Integration\Infrastructure\Connector\Website\WebsitePayloadMapper;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\Json;
use App\Tests\Support\JsonContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class WebsiteApiGatewayTest extends TestCase
{
    private const array ORDER = ['id' => 'ML-7K2P-9QXA', 'reference' => 'ML-7K2P-9QXA', 'placedAt' => '2030-02-03T10:15:00+01:00', 'lines' => [['sku' => 'WEB-STICKER', 'name' => 'Sticker Mousse', 'variant' => null, 'unitPrice' => 400, 'quantity' => 2]], 'goods' => 800, 'shipping' => 450, 'cancelledAt' => null];

    public function testTheOrdersAreReadWithTheTokenAsBearerWithinTimeLimits(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, Json::at($options, 'normalized_headers', 'authorization', 0), Json::at($options, 'normalized_headers', 'accept-encoding', 0), Json::at($options, 'max_redirects'), Json::at($options, 'timeout'), Json::at($options, 'max_duration')];
            $answer = ['orders' => [self::ORDER]];
            self::assertFollowsTheContract('orders', $answer);

            return new JsonMockResponse($answer);
        });

        $sales = self::orders($client, 'https://shop.example');

        self::assertSame([['GET', 'https://shop.example/integrations/orders', 'Authorization: Bearer integration-token', 'Accept-Encoding: identity', 0, 20.0, 60.0]], $requests);
        self::assertSame(['ML-7K2P-9QXA'], array_column(array_map(static fn (ExternalSale|UnreadableSale $sale): array => ['id' => $sale instanceof ExternalSale ? $sale->id : ''], $sales), 'id'));
        $sale = $sales[0];
        self::assertInstanceOf(ExternalSale::class, $sale);
        self::assertSame([800, 450, 0], [$sale->charged->amount(), $sale->shipping->amount(), $sale->fee?->amount()]);
    }

    public function testAnOrderMissingAFieldIsSkippedAndTheOthersAreRead(): void
    {
        $noAmount = ['id' => 'ML-NO-AMOUNT'] + array_diff_key(self::ORDER, ['goods' => 0, 'id' => 0]);
        $noDate = ['placedAt' => ''] + ['id' => 'ML-NO-DATE'] + self::ORDER;
        $noId = ['id' => ' '] + self::ORDER;
        $answer = ['orders' => [['id' => 'ML-1'] + self::ORDER, $noAmount, $noDate, $noId, ['id' => 'ML-2'] + self::ORDER]];

        $sales = self::orders(new MockHttpClient(new JsonMockResponse($answer)), 'https://shop.example');

        self::assertEquals(['ML-1', new UnreadableSale('ML-NO-AMOUNT'), new UnreadableSale('ML-NO-DATE'), new UnreadableSale(''), 'ML-2'], array_map(static fn (ExternalSale|UnreadableSale $sale): UnreadableSale|string => $sale instanceof ExternalSale ? $sale->id : $sale, $sales));
    }

    public function testARedirectIsNotFollowed(): void
    {
        $requested = [];
        $spy = new MockHttpClient(static function (string $method, string $url) use (&$requested): MockResponse {
            $requested[] = $url;

            return new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://93.184.216.35/elsewhere', 'response_headers' => ['Location' => 'https://93.184.216.35/elsewhere']]);
        });

        DomainExceptions::assertThrown(new ServiceUnreachable('Website', 'HTTP 302'), static fn (): array => self::orders(new NoPrivateNetworkHttpClient($spy), 'https://93.184.216.34'));

        self::assertSame(['https://93.184.216.34/integrations/orders'], $requested);
    }

    #[DataProvider('refusals')]
    public function testEachRefusalOfTheSiteIsToldApart(MockResponse $response, DomainException $expected): void
    {
        DomainExceptions::assertThrown($expected, static fn (): array => self::orders(new MockHttpClient($response), 'https://shop.example'));
    }

    /**
     * @return iterable<string, array{MockResponse, DomainException}>
     */
    public static function refusals(): iterable
    {
        $unreachable = new ServiceUnreachable('Website', 'shop.example');

        yield 'a wrong token' => [new MockResponse('{"detail":"token integration-token refused"}', ['http_code' => 401]), new AccessRefused('Website')];
        yield 'a forbidden token' => [new MockResponse('', ['http_code' => 403]), new AccessRefused('Website')];
        yield 'the integration switched off' => [new MockResponse('', ['http_code' => 404]), new IntegrationDisabled('Website')];
        yield 'a failing site' => [new MockResponse('SQLSTATE[08006] at 10.0.0.12', ['http_code' => 500]), new ServiceUnreachable('Website', 'HTTP 500')];
        yield 'no answer' => [new MockResponse('', ['error' => 'Could not resolve host db.internal for token integration-token']), $unreachable];
        yield 'a page that is not JSON' => [new MockResponse('<html>Welcome</html>'), $unreachable];
        yield 'JSON without orders' => [new JsonMockResponse(['status' => 'ok']), $unreachable];
        yield 'orders that are not a list' => [new JsonMockResponse(['orders' => 'maintenance']), $unreachable];
        yield 'an answer longer than five megabytes' => [new MockResponse(['{"orders":[]', str_repeat(' ', 5 * 1024 * 1024), '}']), $unreachable];
    }

    public function testAnAnswerOfFiveMegabytesIsRead(): void
    {
        $body = '{"orders":[]'.str_repeat(' ', 5 * 1024 * 1024 - 13).'}';

        self::assertSame([], self::orders(new MockHttpClient(new MockResponse($body)), 'https://shop.example'));
    }

    #[DataProvider('privateAddresses')]
    public function testAPrivateOrLoopbackAddressIsNeverRequested(string $address, string $host): void
    {
        $requested = [];
        $spy = new MockHttpClient(static function (string $method, string $url) use (&$requested): MockResponse {
            $requested[] = $url;

            return new JsonMockResponse(['orders' => []]);
        });

        DomainExceptions::assertThrown(new ServiceUnreachable('Website', $host), static fn (): array => self::orders(new NoPrivateNetworkHttpClient($spy), $address));

        self::assertSame([], $requested);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function privateAddresses(): iterable
    {
        yield 'loopback' => ['https://127.0.0.1', '127.0.0.1'];
        yield 'loopback by name' => ['https://localhost', 'localhost'];
        yield 'loopback in IPv6' => ['https://[::1]', '[::1]'];
        yield 'private class A' => ['https://10.0.0.5', '10.0.0.5'];
        yield 'private class B' => ['https://172.16.4.2', '172.16.4.2'];
        yield 'private class C' => ['https://192.168.1.10', '192.168.1.10'];
        yield 'cloud metadata' => ['https://169.254.169.254', '169.254.169.254'];
        yield 'unique local IPv6' => ['https://[fd00::1]', '[fd00::1]'];
        yield 'this host' => ['https://0.0.0.0', '0.0.0.0'];
    }

    /**
     * @return list<ExternalSale|UnreadableSale>
     */
    private static function orders(HttpClientInterface $client, string $address): array
    {
        return iterator_to_array((new WebsiteApiGateway($client, new WebsitePayloadMapper()))->paidOrders(new WebsiteAccess($address, 'integration-token', 'Website')), false);
    }

    public function testTheCatalogueIsPutWithTheTokenAsBearerWithinTimeLimits(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, Json::at($options, 'normalized_headers', 'authorization', 0), Json::at($options, 'normalized_headers', 'content-type', 0), Json::at($options, 'normalized_headers', 'accept-encoding', 0), Json::at($options, 'max_redirects'), Json::at($options, 'timeout'), Json::at($options, 'max_duration'), Json::at($options, 'body')];
            self::assertFollowsTheContract('catalogue', Json::string($options, 'body'));
            $answer = ['created' => 1, 'updated' => 0, 'retired' => 2];
            self::assertFollowsTheContract('catalogueChanges', $answer);

            return new JsonMockResponse($answer);
        });

        $changes = self::replace($client, 'https://shop.example');

        self::assertSame([[
            'PUT',
            'https://shop.example/integrations/catalogue',
            'Authorization: Bearer integration-token',
            'Content-Type: application/json',
            'Accept-Encoding: identity',
            0,
            20.0,
            60.0,
            '{"products":[{"id":"01JD3V5M8Q0000000000000001","reference":"STK-001","name":"Mousse","category":"Sticker","displayName":"Sticker Mousse","price":400,"variants":[{"name":null,"sku":"STK-001","stock":3}],"collection":null}]}',
        ]], $requests);
        self::assertSame([1, 0, 2], [$changes->created, $changes->updated, $changes->retired]);
    }

    public function testARedirectOfThePublicationIsNotFollowed(): void
    {
        $requested = [];
        $spy = new MockHttpClient(static function (string $method, string $url) use (&$requested): MockResponse {
            $requested[] = $method.' '.$url;

            return new MockResponse('', ['http_code' => 307, 'redirect_url' => 'https://93.184.216.35/elsewhere', 'response_headers' => ['Location' => 'https://93.184.216.35/elsewhere']]);
        });

        DomainExceptions::assertThrown(new ServiceUnreachable('Website', 'HTTP 307'), static fn (): CatalogueChanges => self::replace(new NoPrivateNetworkHttpClient($spy), 'https://93.184.216.34'));

        self::assertSame(['PUT https://93.184.216.34/integrations/catalogue'], $requested);
    }

    #[DataProvider('refusedPublications')]
    public function testEachRefusalOfAPublicationIsToldApart(MockResponse $response, DomainException $expected): void
    {
        DomainExceptions::assertThrown($expected, static fn (): CatalogueChanges => self::replace(new MockHttpClient($response), 'https://shop.example'));
    }

    /**
     * @return iterable<string, array{MockResponse, DomainException}>
     */
    public static function refusedPublications(): iterable
    {
        $unreachable = new ServiceUnreachable('Website', 'shop.example');

        yield 'a catalogue the site refuses' => [new MockResponse('{"title":"Unprocessable","status":422,"detail":"The sku STK-001 is sent twice."}', ['http_code' => 422]), new CatalogueRefused('Website', 'The sku STK-001 is sent twice.')];
        yield 'a refusal longer than a sentence' => [new MockResponse((string) json_encode(['detail' => str_repeat('a', 1_000)]), ['http_code' => 422]), new CatalogueRefused('Website', str_repeat('a', 300))];
        yield 'a refusal without reason' => [new MockResponse('<html>Unprocessable</html>', ['http_code' => 422]), new CatalogueRefused('Website', 'HTTP 422')];
        yield 'a refusal longer than five megabytes' => [new MockResponse(['{"detail":"', str_repeat('a', 5 * 1024 * 1024), '"}'], ['http_code' => 422]), $unreachable];
        yield 'a wrong token' => [new MockResponse('{"detail":"token integration-token refused"}', ['http_code' => 401]), new AccessRefused('Website')];
        yield 'the integration switched off' => [new MockResponse('', ['http_code' => 404]), new IntegrationDisabled('Website')];
        yield 'a failing site' => [new MockResponse('SQLSTATE[08006] at 10.0.0.12', ['http_code' => 500]), new ServiceUnreachable('Website', 'HTTP 500')];
        yield 'no answer' => [new MockResponse('', ['error' => 'Could not resolve host db.internal for token integration-token']), $unreachable];
        yield 'a page that is not JSON' => [new MockResponse('<html>Welcome</html>'), $unreachable];
        yield 'JSON without the counts' => [new JsonMockResponse(['status' => 'ok']), $unreachable];
        yield 'an answer longer than five megabytes' => [new MockResponse(['{"created":1,"updated":0,"retired":0', str_repeat(' ', 5 * 1024 * 1024), '}']), $unreachable];
    }

    public function testACatalogueIsNeverPutOnAPrivateNetwork(): void
    {
        $requested = [];
        $spy = new MockHttpClient(static function (string $method, string $url) use (&$requested): MockResponse {
            $requested[] = $url;

            return new JsonMockResponse(['created' => 0, 'updated' => 0, 'retired' => 0]);
        });

        DomainExceptions::assertThrown(new ServiceUnreachable('Website', '10.0.0.5'), static fn (): CatalogueChanges => self::replace(new NoPrivateNetworkHttpClient($spy), 'https://10.0.0.5'));

        self::assertSame([], $requested);
    }

    /**
     * @param array<string, mixed>|string $payload
     */
    private static function assertFollowsTheContract(string $definition, array|string $payload): void
    {
        JsonContract::assertValid('website', $definition, json_decode(\is_string($payload) ? $payload : json_encode($payload, \JSON_THROW_ON_ERROR), flags: \JSON_THROW_ON_ERROR), 'the '.$definition.' of WebsiteApiGatewayTest');
    }

    private static function replace(HttpClientInterface $client, string $address): CatalogueChanges
    {
        return (new WebsiteApiGateway($client, new WebsitePayloadMapper()))->replaceCatalogue(
            new WebsiteAccess($address, 'integration-token', 'Website'),
            [new StockedProduct('01JD3V5M8Q0000000000000001', 'STK-001', 'Mousse', 'Sticker', 'Sticker Mousse', Money::cents(400), [new StockedItem(null, 'STK-001', 3)])],
        );
    }
}
