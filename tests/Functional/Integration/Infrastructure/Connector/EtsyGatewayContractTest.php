<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Infrastructure\Connector\Etsy\EtsyApp;
use App\Integration\Infrastructure\Connector\Etsy\EtsyHttp;
use App\Integration\Infrastructure\Connector\Etsy\EtsyListingsApi;
use App\Integration\Infrastructure\Connector\Etsy\EtsyListingsGateway;
use App\Integration\Infrastructure\Connector\Etsy\EtsyReceipts;
use App\Integration\Infrastructure\Connector\Etsy\EtsyShopApi;
use App\Integration\Infrastructure\Connector\Etsy\EtsyShopGateway;
use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class EtsyGatewayContractTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/etsy/';
    private const int NOW = 1_893_542_400 + 3_600;

    /**
     * @return iterable<string, array{\Closure(): EtsyShopGateway}>
     */
    public static function shopGateways(): iterable
    {
        yield 'the fake' => [static fn (): EtsyShopGateway => self::fake()];
        yield 'the real gateway' => [static fn (): EtsyShopGateway => new EtsyShopApi(new EtsyHttp(self::serving(), new MockClock()), new MockClock('@'.self::NOW))];
    }

    /**
     * @return iterable<string, array{\Closure(): EtsyListingsGateway}>
     */
    public static function listingsGateways(): iterable
    {
        yield 'the fake' => [static fn (): EtsyListingsGateway => self::fake()];
        yield 'the real gateway' => [static fn (): EtsyListingsGateway => new EtsyListingsApi(new EtsyHttp(self::serving(), new MockClock()))];
    }

    /**
     * @param \Closure(): EtsyShopGateway $gateway
     */
    #[DataProvider('shopGateways')]
    public function testThePaidReceiptsOfTheFixturesComeWithTheirLedgerAndPayments(\Closure $gateway): void
    {
        $paid = $gateway()->paidReceipts(new EtsyApp('key', 'secret'), 'token', '42', null);

        $ledger = self::read('ledger.json');
        self::assertEquals(new EtsyReceipts(Json::objects(self::read('receipts.json'), 'results'), Json::objects($ledger, 'entries'), Json::objects($ledger, 'payments')), $paid);
        self::assertSame([3_100_000_001, 3_100_000_002], array_column($paid->receipts, 'receipt_id'));
    }

    /**
     * @param \Closure(): EtsyListingsGateway $gateway
     */
    #[DataProvider('listingsGateways')]
    public function testTheActiveListingsOfTheFixtureAreReturned(\Closure $gateway): void
    {
        $listings = iterator_to_array($gateway()->activeListings(new EtsyApp('key', 'secret'), 'token', '42'), false);

        self::assertEquals(Json::array(self::read('listings.json'), 'results'), $listings);
    }

    /**
     * @param \Closure(): EtsyListingsGateway $gateway
     */
    #[DataProvider('listingsGateways')]
    public function testTheDescribedListingsOfTheFixtureAreReturned(\Closure $gateway): void
    {
        $listings = iterator_to_array($gateway()->describedListings(new EtsyApp('key', 'secret'), 'token', '42'), false);

        self::assertEquals(Json::array(self::read('listings.json'), 'results'), $listings);
    }

    /**
     * @param \Closure(): EtsyListingsGateway $gateway
     */
    #[DataProvider('listingsGateways')]
    public function testTheInventoryOfAListingIsTheOneOfTheFixture(\Closure $gateway): void
    {
        $inventory = $gateway()->inventory(new EtsyApp('key', 'secret'), 'token', '1500000002');

        self::assertEquals(Json::array(self::read('listings.json'), 'results', 1, 'inventory'), $inventory);
    }

    private static function fake(): FakeEtsyGateway
    {
        return new FakeEtsyGateway(new MockClock('@'.self::NOW), self::FIXTURES.'receipts.json', self::FIXTURES.'listings.json', self::FIXTURES.'ledger.json');
    }

    private static function serving(): MockHttpClient
    {
        $receipts = Json::array(self::read('receipts.json'), 'results');
        $ledger = self::read('ledger.json');
        $listings = Json::array(self::read('listings.json'), 'results');
        $oldest = min([...array_map(static fn (mixed $receipt): int => Json::int($receipt, 'create_timestamp'), $receipts), \PHP_INT_MAX]);

        return new MockHttpClient(static function (string $method, string $url) use ($receipts, $ledger, $listings, $oldest): MockResponse {
            $path = (string) parse_url($url, \PHP_URL_PATH);
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            if (1 === preg_match('~/listings/(\d+)/inventory$~', $path, $listing)) {
                foreach ($listings as $candidate) {
                    if ((string) Json::int($candidate, 'listing_id') === $listing[1]) {
                        return new JsonMockResponse(Json::array($candidate, 'inventory'));
                    }
                }
            }
            if (1 === preg_match('~/receipts/(\d+)/payments$~', $path, $receipt)) {
                return new JsonMockResponse(['results' => array_values(array_filter(Json::array($ledger, 'payments'), static fn (mixed $payment): bool => (string) Json::int($payment, 'receipt_id') === $receipt[1]))]);
            }

            return new JsonMockResponse(['results' => match (true) {
                str_ends_with($path, '/receipts') => $receipts,
                str_ends_with($path, '/payment-account/ledger-entries') => (string) $oldest === Json::string($query, 'min_created') ? Json::array($ledger, 'entries') : [],
                str_ends_with($path, '/listings') => $listings,
                default => throw new \LogicException('Unexpected Etsy request '.$url),
            }]);
        }, 'https://api.etsy.com');
    }

    /**
     * @return array<mixed>
     */
    private static function read(string $file): array
    {
        return Json::decode((string) file_get_contents(self::FIXTURES.$file));
    }
}
