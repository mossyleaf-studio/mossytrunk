<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Integration\Infrastructure\Connector\Website\WebsiteAccess;
use App\Integration\Infrastructure\Connector\Website\WebsiteApiGateway;
use App\Integration\Infrastructure\Connector\Website\WebsiteGateway;
use App\Integration\Infrastructure\Connector\Website\WebsitePayloadMapper;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WebsiteGatewayContractTest extends TestCase
{
    private const string FIXTURE = __DIR__.'/../../../../Fixtures/website/orders.json';

    /**
     * @return iterable<string, array{\Closure(): WebsiteGateway}>
     */
    public static function gateways(): iterable
    {
        yield 'the fake' => [static fn (): WebsiteGateway => new FakeWebsiteGateway(new WebsitePayloadMapper(), self::FIXTURE)];
        yield 'the real gateway' => [static fn (): WebsiteGateway => new WebsiteApiGateway(
            new MockHttpClient(new MockResponse((string) file_get_contents(self::FIXTURE), ['response_headers' => ['Content-Type' => 'application/json']])),
            new WebsitePayloadMapper(),
        )];
    }

    /**
     * @param \Closure(): WebsiteGateway $gateway
     */
    #[DataProvider('gateways')]
    public function testThePaidOrdersOfTheFixtureAreReturned(\Closure $gateway): void
    {
        $orders = iterator_to_array($gateway()->paidOrders(new WebsiteAccess('https://shop.example', 'integration-token', 'Website')), false);

        self::assertEquals((new WebsitePayloadMapper())->sales(Json::array(Json::decode((string) file_get_contents(self::FIXTURE)), 'orders')), $orders);
        self::assertSame(['ML-7K2P-9QXA', 'ML-3D8H-4TNC'], array_column($orders, 'id'));
    }
}
