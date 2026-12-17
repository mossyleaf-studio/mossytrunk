<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Application\Exception\ServiceNotConnected;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Infrastructure\Connector\Etsy\EtsyApp;
use App\Integration\Infrastructure\Connector\Etsy\EtsyHttp;
use App\Integration\Infrastructure\Connector\Etsy\EtsyListingsApi;
use App\Integration\Infrastructure\Connector\Etsy\EtsyOAuth;
use App\Integration\Infrastructure\Connector\Etsy\EtsyShopApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class EtsyApiGatewayTest extends TestCase
{
    public function testPaidReceiptsAreTheReceiptsTheLedgerSinceTheOldestOneAndTheirPayments(): void
    {
        $requests = [];
        $responses = [
            new JsonMockResponse(['results' => [[
                'receipt_id' => 1,
                'create_timestamp' => 1_893_456_000,
                'total_shipping_cost' => ['amount' => 0, 'divisor' => 100],
                'transactions' => [['transaction_id' => 11, 'listing_id' => 7, 'title' => 'Sticker', 'quantity' => 1, 'price' => ['amount' => 400, 'divisor' => 100]]],
            ]]]),
            new JsonMockResponse(['results' => [
                ['entry_id' => 1, 'ledger_type' => 'transaction', 'reference_type' => 'transaction', 'reference_id' => '11', 'amount' => -26],
                ['entry_id' => 2, 'ledger_type' => 'PAYMENT_PROCESSING_FEE', 'reference_type' => 'payment', 'reference_id' => '91', 'amount' => -46],
            ]]),
            new JsonMockResponse(['results' => []]),
            new JsonMockResponse(['results' => [['payment_id' => 91, 'receipt_id' => 1, 'amount_fees' => ['amount' => 46, 'divisor' => 100], 'adjusted_fees' => null]]]),
        ];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requests, &$responses): MockResponse {
            $requests[] = $url;

            return array_shift($responses) ?? throw new \LogicException('Unexpected Etsy request.');
        }, 'https://api.etsy.com');
        $gateway = new EtsyShopApi(new EtsyHttp($client, new MockClock()), new MockClock('@'.(1_893_456_000 + 40 * 86_400)));

        $paid = $gateway->paidReceipts(new EtsyApp('key', 'secret'), 'token', '42', null);

        self::assertSame([1], array_column($paid->receipts, 'receipt_id'));
        self::assertSame([1, 2], array_column($paid->entries, 'entry_id'));
        self::assertSame([91], array_column($paid->payments, 'payment_id'));
        self::assertStringContainsString('/shops/42/receipts?was_paid=true&limit=100&offset=0', $requests[0]);
        self::assertStringContainsString('/shops/42/payment-account/ledger-entries?min_created=1893456000&max_created=1896047999&limit=100', $requests[1]);
        self::assertStringContainsString('min_created=1896048000&max_created=1896912000', $requests[2]);
        self::assertStringContainsString('/shops/42/receipts/1/payments', $requests[3]);
    }

    public function testAskingSinceADateReadsOnlyReceiptsCreatedFromThenAndTheLedgerFromTheOldestOne(): void
    {
        $requests = [];
        $responses = [
            new JsonMockResponse(['results' => [[
                'receipt_id' => 1,
                'create_timestamp' => 1_893_456_000,
                'total_shipping_cost' => ['amount' => 0, 'divisor' => 100],
                'transactions' => [['transaction_id' => 11, 'listing_id' => 7, 'title' => 'Sticker', 'quantity' => 1, 'price' => ['amount' => 400, 'divisor' => 100]]],
            ]]]),
            new JsonMockResponse(['results' => []]),
            new JsonMockResponse(['results' => []]),
        ];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requests, &$responses): MockResponse {
            $requests[] = $url;

            return array_shift($responses) ?? throw new \LogicException('Unexpected Etsy request.');
        }, 'https://api.etsy.com');
        $gateway = new EtsyShopApi(new EtsyHttp($client, new MockClock()), new MockClock('@'.(1_893_456_000 + 86_400)));

        $gateway->paidReceipts(new EtsyApp('key', 'secret'), 'token', '42', new \DateTimeImmutable('@1893400000'));

        self::assertStringContainsString('/shops/42/receipts?was_paid=true&min_created=1893400000&limit=100&offset=0', $requests[0]);
        self::assertStringContainsString('ledger-entries?min_created=1893456000', $requests[1]);
        self::assertCount(3, $requests);
    }

    public function testDescribedListingsAreTheActiveListingsWithTheirInventoryAndTheirTranslations(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requests): MockResponse {
            $requests[] = $url;

            return new JsonMockResponse(['count' => 1, 'results' => [['listing_id' => 7, 'language' => 'fr', 'description' => 'Sticker mat.']]]);
        }, 'https://api.etsy.com');
        $gateway = new EtsyListingsApi(new EtsyHttp($client, new MockClock()));

        $listings = iterator_to_array($gateway->describedListings(new EtsyApp('key', 'secret'), 'token', '42'), false);

        self::assertSame([['listing_id' => 7, 'language' => 'fr', 'description' => 'Sticker mat.']], $listings);
        self::assertSame(['https://api.etsy.com/v3/application/shops/42/listings?state=active&includes=Inventory%2CTranslations&limit=100&offset=0'], $requests);
    }

    public function testDescribedListingsThatCannotBeReadMakeEtsyUnreachable(): void
    {
        $client = new MockHttpClient(new MockResponse('<html>maintenance</html>'), 'https://api.etsy.com');
        $gateway = new EtsyListingsApi(new EtsyHttp($client, new MockClock()));

        $this->expectException(ServiceUnreachable::class);

        iterator_to_array($gateway->describedListings(new EtsyApp('key', 'secret'), 'token', '42'), false);
    }

    public function testTheReasonGivenToTheUserRepeatsNeitherTheUrlNorTheAnswer(): void
    {
        $app = new EtsyApp('key', 'secret');
        $calls = [
            'client error' => [new MockResponse('{"error":"bad listing"}', ['http_code' => 400]), 'api.etsy.com HTTP 400', static fn (MockHttpClient $client): mixed => (new EtsyShopApi(new EtsyHttp($client, new MockClock()), new MockClock()))->receipt($app, 'token', '42', '1')],
            'server error' => [new MockResponse('{"error":"boom"}', ['http_code' => 503]), 'api.etsy.com', static fn (MockHttpClient $client): mixed => (new EtsyShopApi(new EtsyHttp($client, new MockClock()), new MockClock()))->receipt($app, 'token', '42', '1')],
            'transport error' => [new MockResponse('', ['error' => 'reset on https://api.etsy.com/v3/application/shops/42']), 'api.etsy.com', static fn (MockHttpClient $client): mixed => (new EtsyShopApi(new EtsyHttp($client, new MockClock()), new MockClock()))->receipt($app, 'token', '42', '1')],
            'token refused' => [new MockResponse('{"error":"invalid_grant"}', ['http_code' => 400]), 'api.etsy.com', static fn (MockHttpClient $client): mixed => (new EtsyOAuth($client, new MockClock()))->refresh($app, 'old')],
        ];

        foreach ($calls as $name => [$response, $reason, $call]) {
            try {
                $call(new MockHttpClient($response, 'https://api.etsy.com'));
                self::fail($name.' should make Etsy unreachable.');
            } catch (ServiceUnreachable $exception) {
                self::assertSame(['service' => 'Etsy', 'reason' => $reason], $exception->parameters(), $name);
            }
        }
    }

    public function testAReceiptWithoutPaymentHasNoPayment(): void
    {
        $responses = [
            new JsonMockResponse(['results' => [[
                'receipt_id' => 1,
                'create_timestamp' => 1_893_456_000,
                'total_shipping_cost' => ['amount' => 0, 'divisor' => 100],
                'transactions' => [['transaction_id' => 11, 'listing_id' => 7, 'title' => 'Sticker', 'quantity' => 1, 'price' => ['amount' => 400, 'divisor' => 100]]],
            ]]]),
            new JsonMockResponse(['results' => [['entry_id' => 1, 'ledger_type' => 'transaction', 'reference_type' => 'transaction', 'reference_id' => '11', 'amount' => -26]]]),
            new JsonMockResponse(['error' => 'Payment not found'], ['http_code' => 404]),
        ];
        $client = new MockHttpClient(static function () use (&$responses): MockResponse {
            return array_shift($responses) ?? throw new \LogicException('Unexpected Etsy request.');
        }, 'https://api.etsy.com');
        $gateway = new EtsyShopApi(new EtsyHttp($client, new MockClock()), new MockClock('@'.(1_893_456_000 + 86_400)));

        $paid = $gateway->paidReceipts(new EtsyApp('key', 'secret'), 'token', '42', null);

        self::assertSame([1], array_column($paid->receipts, 'receipt_id'));
        self::assertSame([], $paid->payments);
    }

    public function testWithoutReceiptsNothingElseIsRead(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requests): MockResponse {
            $requests[] = $url;

            return new JsonMockResponse(['results' => []]);
        }, 'https://api.etsy.com');
        $gateway = new EtsyShopApi(new EtsyHttp($client, new MockClock()), new MockClock());

        $paid = $gateway->paidReceipts(new EtsyApp('key', 'secret'), 'token', '42', null);

        self::assertSame([[], [], []], [$paid->receipts, $paid->entries, $paid->payments]);
        self::assertCount(1, $requests);
    }

    public function testARateLimitedRequestIsRetriedAfterTheDelayEtsyAsksFor(): void
    {
        $clock = new MockClock('2030-01-01 10:00:00');
        $client = new MockHttpClient([
            new MockResponse('{"error":"slow down"}', ['http_code' => 429, 'response_headers' => ['Retry-After: 2']]),
            new JsonMockResponse(['receipt_id' => 1]),
        ], 'https://api.etsy.com');

        $receipt = (new EtsyShopApi(new EtsyHttp($client, $clock), $clock))->receipt(new EtsyApp('key', 'secret'), 'token', '42', '1');

        self::assertSame(['receipt_id' => 1], $receipt);
        self::assertSame('2030-01-01 10:00:02', $clock->now()->format('Y-m-d H:i:s'));
    }

    public function testARateLimitThatNeverEndsGivesUpAfterAFewShortWaits(): void
    {
        $clock = new MockClock('2030-01-01 10:00:00');
        $start = $clock->now()->getTimestamp();
        $requests = 0;
        $client = new MockHttpClient(static function () use (&$requests): MockResponse {
            ++$requests;

            return new MockResponse('{"error":"slow down"}', ['http_code' => 429, 'response_headers' => ['Retry-After: 3600']]);
        }, 'https://api.etsy.com');

        try {
            (new EtsyShopApi(new EtsyHttp($client, $clock), $clock))->receipt(new EtsyApp('key', 'secret'), 'token', '42', '1');
            self::fail('A rate limit that never ends should make Etsy unreachable.');
        } catch (ServiceUnreachable $exception) {
            self::assertSame(['service' => 'Etsy', 'reason' => 'api.etsy.com HTTP 429'], $exception->parameters());
        }

        self::assertSame(4, $requests);
        self::assertLessThanOrEqual(30, $clock->now()->getTimestamp() - $start);
    }

    public function testARefusedTokenAsksTheUserToReconnect(): void
    {
        $client = new MockHttpClient(new MockResponse('{"error":"invalid_token"}', ['http_code' => 401]), 'https://api.etsy.com');

        $this->expectException(ServiceNotConnected::class);

        (new EtsyShopApi(new EtsyHttp($client, new MockClock()), new MockClock()))->receipt(new EtsyApp('key', 'secret'), 'token', '42', '1');
    }

    public function testATokenAnswerWithoutAnAccessTokenIsRefused(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['refresh_token' => 'refresh', 'expires_in' => 3600]), 'https://api.etsy.com');

        $this->expectException(ServiceUnreachable::class);

        (new EtsyOAuth($client, new MockClock()))->refresh(new EtsyApp('key', 'secret'), 'old');
    }

    public function testTheAuthorizationUrlAsksForTheScopesWithTheChallenge(): void
    {
        $url = (new EtsyOAuth(new MockHttpClient(), new MockClock()))->authorizationUrl(new EtsyApp('key', 'secret'), 'https://app.test/callback', 'state-1', 'challenge-1');

        self::assertStringStartsWith('https://www.etsy.com/oauth/connect?response_type=code&redirect_uri=https%3A%2F%2Fapp.test%2Fcallback&scope=transactions_r%20shops_r%20listings_r%20listings_w&client_id=key&state=state-1&code_challenge=challenge-1', $url);
    }

    public function testTheCodeIsExchangedForTokensThatExpireAfterTheGivenDelay(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, \is_string($options['body'] ?? null) ? $options['body'] : ''];

            return new JsonMockResponse(['access_token' => 'access', 'refresh_token' => 'refresh', 'expires_in' => 3600]);
        }, 'https://api.etsy.com');

        $tokens = (new EtsyOAuth($client, new MockClock('2030-01-01 10:00:00')))->exchangeCode(new EtsyApp('key', 'secret'), 'code', 'verifier', 'https://app.test/callback');

        self::assertSame(['access', 'refresh', '2030-01-01 11:00:00'], [$tokens->accessToken, $tokens->refreshToken, $tokens->expiresAt->format('Y-m-d H:i:s')]);
        self::assertSame('POST', $requests[0][0]);
        self::assertStringEndsWith('/v3/public/oauth/token', $requests[0][1]);
        self::assertStringContainsString('grant_type=authorization_code', $requests[0][2]);
        self::assertStringContainsString('code_verifier=verifier', $requests[0][2]);
    }
}
