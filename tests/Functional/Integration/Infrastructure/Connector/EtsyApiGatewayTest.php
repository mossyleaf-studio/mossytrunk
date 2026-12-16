<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Infrastructure\Connector\Etsy\EtsyApiGateway;
use App\Integration\Infrastructure\Connector\Etsy\EtsyApp;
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
        $gateway = new EtsyApiGateway($client, new MockClock('@'.(1_893_456_000 + 40 * 86_400)));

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
        $gateway = new EtsyApiGateway($client, new MockClock('@'.(1_893_456_000 + 86_400)));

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
        $gateway = new EtsyApiGateway($client, new MockClock());

        $listings = iterator_to_array($gateway->describedListings(new EtsyApp('key', 'secret'), 'token', '42'), false);

        self::assertSame([['listing_id' => 7, 'language' => 'fr', 'description' => 'Sticker mat.']], $listings);
        self::assertSame(['https://api.etsy.com/v3/application/shops/42/listings?state=active&includes=Inventory%2CTranslations&limit=100&offset=0'], $requests);
    }

    public function testDescribedListingsThatCannotBeReadMakeEtsyUnreachable(): void
    {
        $client = new MockHttpClient(new MockResponse('<html>maintenance</html>'), 'https://api.etsy.com');
        $gateway = new EtsyApiGateway($client, new MockClock());

        $this->expectException(ServiceUnreachable::class);

        iterator_to_array($gateway->describedListings(new EtsyApp('key', 'secret'), 'token', '42'), false);
    }

    public function testTheReasonGivenToTheUserRepeatsNeitherTheUrlNorTheAnswer(): void
    {
        $app = new EtsyApp('key', 'secret');
        $calls = [
            'client error' => [new MockResponse('{"error":"bad listing"}', ['http_code' => 400]), 'api.etsy.com HTTP 400', static fn (EtsyApiGateway $gateway): mixed => $gateway->receipt($app, 'token', '42', '1')],
            'server error' => [new MockResponse('{"error":"boom"}', ['http_code' => 503]), 'api.etsy.com', static fn (EtsyApiGateway $gateway): mixed => $gateway->receipt($app, 'token', '42', '1')],
            'transport error' => [new MockResponse('', ['error' => 'reset on https://api.etsy.com/v3/application/shops/42']), 'api.etsy.com', static fn (EtsyApiGateway $gateway): mixed => $gateway->receipt($app, 'token', '42', '1')],
            'token refused' => [new MockResponse('{"error":"invalid_grant"}', ['http_code' => 400]), 'api.etsy.com', static fn (EtsyApiGateway $gateway): mixed => $gateway->refresh($app, 'old')],
        ];

        foreach ($calls as $name => [$response, $reason, $call]) {
            $gateway = new EtsyApiGateway(new MockHttpClient($response, 'https://api.etsy.com'), new MockClock());
            try {
                $call($gateway);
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
        $gateway = new EtsyApiGateway($client, new MockClock('@'.(1_893_456_000 + 86_400)));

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
        $gateway = new EtsyApiGateway($client, new MockClock());

        $paid = $gateway->paidReceipts(new EtsyApp('key', 'secret'), 'token', '42', null);

        self::assertSame([[], [], []], [$paid->receipts, $paid->entries, $paid->payments]);
        self::assertCount(1, $requests);
    }
}
