<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Application\CatalogueChanges;
use App\Integration\Application\StockedCategory;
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
use App\Tests\Support\JsonContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WebsiteGatewayContractTest extends TestCase
{
    private const string FIXTURE = __DIR__.'/../../../../Fixtures/website/orders.json';

    /**
     * @return iterable<string, array{\Closure(): array{WebsiteGateway, \Closure(): mixed}}>
     */
    public static function publishingGateways(): iterable
    {
        yield 'the fake' => [static function (): array {
            $fake = new FakeWebsiteGateway(new WebsitePayloadMapper(), self::FIXTURE);

            return [$fake, static fn (): array => $fake->leftOut()];
        }];
        yield 'the real gateway' => [static function (): array {
            $answer = new JsonMockResponse(['created' => 1, 'updated' => 0, 'retired' => 0]);
            $gateway = new WebsiteApiGateway(new MockHttpClient($answer), new WebsitePayloadMapper());

            return [$gateway, static fn (): mixed => Json::at(Json::decode(Json::string($answer->getRequestOptions(), 'body')), 'leftOut')];
        }];
    }

    /**
     * @param \Closure(): array{WebsiteGateway, \Closure(): mixed} $publishing
     */
    #[DataProvider('publishingGateways')]
    public function testACatalogueIsTakenWithTheOrdersLeftOut(\Closure $publishing): void
    {
        [$gateway, $leftOutReceived] = $publishing();
        $product = new StockedProduct('01JD3V5M8Q0000000000000001', 'STK-001', 'Mousse', new StockedCategory('01JD3V5M8Q00000000000000T2', 'Sticker'), 'Sticker Mousse', Money::cents(400), [new StockedItem(null, 'STK-001', 3, Money::cents(400))]);

        $changes = $gateway->replaceCatalogue(new WebsiteAccess('https://shop.example', 'integration-token', 'Website'), [$product], [], ['ML-7K2P-9QXA']);

        self::assertEquals(new CatalogueChanges(1, 0, 0), $changes);
        self::assertSame(['ML-7K2P-9QXA'], $leftOutReceived());
    }

    /**
     * @return iterable<string, array{\Closure(): WebsiteGateway}>
     */
    public static function gateways(): iterable
    {
        yield 'the fake' => [static fn (): WebsiteGateway => new FakeWebsiteGateway(new WebsitePayloadMapper(), self::FIXTURE)];
        yield 'the real gateway' => [static fn (): WebsiteGateway => new WebsiteApiGateway(
            new MockHttpClient(self::site(...)),
            new WebsitePayloadMapper(),
        )];
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function site(string $method, string $url, array $options): MockResponse
    {
        if ('PUT' !== $method) {
            return new MockResponse((string) file_get_contents(self::FIXTURE), ['response_headers' => ['Content-Type' => 'application/json']]);
        }
        JsonContract::assertValid('website', 'catalogue', json_decode(Json::string($options, 'body'), flags: \JSON_THROW_ON_ERROR), 'the catalogue of WebsiteGatewayContractTest');

        return new JsonMockResponse(['created' => 1, 'updated' => 0, 'retired' => 0]);
    }

    /**
     * @param \Closure(): WebsiteGateway $gateway
     */
    #[DataProvider('gateways')]
    public function testAProductPublishedWithItsCategoryIsCountedAsCreated(\Closure $gateway): void
    {
        $product = new StockedProduct('01JD3V5M8Q0000000000000001', 'STK-001', 'Mousse', new StockedCategory('01JD3V5M8Q00000000000000T2', 'Sticker'), 'Sticker Mousse', Money::cents(400), [new StockedItem(null, 'STK-001', 3, Money::cents(400))]);

        $changes = $gateway()->replaceCatalogue(new WebsiteAccess('https://shop.example', 'integration-token', 'Website'), [$product], [], []);

        self::assertEquals(new CatalogueChanges(1, 0, 0), $changes);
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
            [new StockedProduct('01JD3V5M8Q0000000000000001', 'STK-001', 'Mousse', new StockedCategory('01JD3V5M8Q00000000000000T2', 'Sticker'), 'Sticker Mousse', Money::cents(400), [new StockedItem(null, 'STK-001', 3, Money::cents(400))])],
            [new UpcomingEvent('01JD3V5M8Q00000000000000E1', 'Japan Expo', 'Villepinte', '2030-07-04', '2030-07-07')],
            [],
        );

        self::assertSame([1, 0, 0], [$changes->created, $changes->updated, $changes->retired]);
    }
}
