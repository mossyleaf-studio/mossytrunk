<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Application\StockedItem;
use App\Integration\Application\StockedProduct;
use App\Integration\Application\UpcomingEvent;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Integration\Infrastructure\Connector\Website\WebsiteAccess;
use App\Integration\Infrastructure\Connector\Website\WebsiteApiGateway;
use App\Integration\Infrastructure\Connector\Website\WebsiteGateway;
use App\Integration\Infrastructure\Connector\Website\WebsitePayloadMapper;
use App\Shared\Domain\Money;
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
            new MockHttpClient(static fn (string $method): MockResponse => new MockResponse(
                'PUT' === $method ? '{"created":1,"updated":0,"retired":0}' : (string) file_get_contents(self::FIXTURE),
                ['response_headers' => ['Content-Type' => 'application/json']],
            )),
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

    /**
     * @param \Closure(): WebsiteGateway $gateway
     */
    #[DataProvider('gateways')]
    public function testACatalogueSentWithItsUpcomingEventsAnswersWhatChanged(\Closure $gateway): void
    {
        $changes = $gateway()->replaceCatalogue(
            new WebsiteAccess('https://shop.example', 'integration-token', 'Website'),
            [new StockedProduct('01JD3V5M8Q0000000000000001', 'STK-001', 'Mousse', 'Sticker', 'Sticker Mousse', Money::cents(400), [new StockedItem(null, 'STK-001', 3)])],
            [new UpcomingEvent('01JD3V5M8Q00000000000000E1', 'Japan Expo', 'Villepinte', '2030-07-04', '2030-07-07')],
        );

        self::assertSame([1, 0, 0], [$changes->created, $changes->updated, $changes->retired]);
    }
}
