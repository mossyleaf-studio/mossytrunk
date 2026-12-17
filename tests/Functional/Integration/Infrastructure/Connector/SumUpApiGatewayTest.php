<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Application\Exception\ServiceUnavailable;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\UnreadableSale;
use App\Integration\Infrastructure\Connector\SumUp\SumUpApiGateway;
use App\Integration\Infrastructure\Connector\SumUp\SumUpCredentials;
use App\Integration\Infrastructure\Connector\SumUp\SumUpPayloadMapper;
use App\Tests\Support\Json;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SumUpApiGatewayTest extends TestCase
{
    public function testFollowsPaginationAndLoadsProducts(): void
    {
        $requests = [];
        $responses = [
            new JsonMockResponse(['items' => [['id' => 'a', 'transaction_code' => 'T1', 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 10.0]], 'links' => [['rel' => 'next', 'href' => 'limit=100&oldest_ref=a&order=ascending']]]),
            new JsonMockResponse(['id' => 'a', 'transaction_code' => 'T1', 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 10.0, 'tip_amount' => 1.0, 'products' => [['name' => 'Sticker', 'price' => 4.0, 'price_with_vat' => 4.0, 'quantity' => 3]]]),
            new JsonMockResponse(['items' => [], 'links' => []]),
        ];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests, &$responses): MockResponse {
            $requests[] = [$url, Json::at($options, 'normalized_headers', 'authorization', 0)];

            return array_shift($responses) ?? throw new \LogicException('Unexpected SumUp request.');
        }, 'https://api.sumup.com');

        $transactions = iterator_to_array((new SumUpApiGateway($client, new SumUpPayloadMapper()))->successfulPayments(new SumUpCredentials('sup_sk_test', 'MCODE'), null), false);

        self::assertCount(1, $transactions);
        self::assertInstanceOf(ExternalSale::class, $transactions[0]);
        self::assertSame('T1', $transactions[0]->id);
        self::assertSame(900, $transactions[0]->charged->amount(), 'tip excluded');
        self::assertSame('Sticker', $transactions[0]->lines[0]->name);
        self::assertSame(400, $transactions[0]->lines[0]->unitPrice->amount());
        self::assertSame(3, $transactions[0]->lines[0]->quantity);

        self::assertStringContainsString('/v2.1/merchants/MCODE/transactions/history?order=ascending&limit=100&statuses%5B%5D=SUCCESSFUL&types%5B%5D=PAYMENT', $requests[0][0]);
        self::assertSame('https://api.sumup.com/v2.1/merchants/MCODE/transactions?id=a', $requests[1][0]);
        self::assertStringContainsString('oldest_ref=a', $requests[2][0]);
        self::assertSame('Authorization: Bearer sup_sk_test', $requests[0][1]);
    }

    public function testAskingSinceADateOnlyReadsTransactionsFromThen(): void
    {
        $requested = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requested): MockResponse {
            $requested[] = $url;

            return new JsonMockResponse(['items' => [], 'links' => []]);
        }, 'https://api.sumup.com');

        iterator_to_array((new SumUpApiGateway($client, new SumUpPayloadMapper()))->successfulPayments(new SumUpCredentials('sup_sk_test', 'MCODE'), new \DateTimeImmutable('2030-03-14T10:00:00+01:00')), false);

        self::assertCount(1, $requested);
        self::assertStringContainsString('oldest_time=2030-03-14T09%3A00%3A00%2B00%3A00', $requested[0]);
    }

    public function testAnOnlinePaymentIsSkippedBeforeItsDetailIsRead(): void
    {
        $requested = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requested): MockResponse {
            $requested[] = $url;
            if (str_contains($url, '/transactions/history?')) {
                return new JsonMockResponse(['items' => [
                    ['id' => 'web', 'transaction_code' => 'T-WEB', 'timestamp' => '2030-03-14T09:00:00Z', 'amount' => 12.0, 'payment_type' => 'ECOM'],
                    ['id' => 'stand', 'transaction_code' => 'T-STAND', 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 4.0, 'payment_type' => 'POS'],
                ], 'links' => []]);
            }

            return new JsonMockResponse(['products' => [['name' => 'Sticker', 'price_with_vat' => 4.0, 'quantity' => 1]]]);
        }, 'https://api.sumup.com');

        $transactions = iterator_to_array((new SumUpApiGateway($client, new SumUpPayloadMapper()))->successfulPayments(new SumUpCredentials('sup_sk_test', 'MCODE'), null), false);

        self::assertSame(['T-STAND'], array_column($transactions, 'id'));
        self::assertCount(2, $requested);
        self::assertSame('https://api.sumup.com/v2.1/merchants/MCODE/transactions?id=stand', $requested[1]);
        self::assertStringNotContainsString('payment_types', $requested[0], 'an include-list would drop the types SumUp adds later');
    }

    public function testAnOnlinePaymentOnlyItsDetailTellsApartIsSkippedToo(): void
    {
        $client = new MockHttpClient(static function (string $method, string $url): MockResponse {
            if (str_contains($url, '/transactions/history?')) {
                return new JsonMockResponse(['items' => [
                    ['id' => 'web', 'transaction_code' => 'T-WEB', 'timestamp' => '2030-03-14T09:00:00Z', 'amount' => 12.0],
                    ['id' => 'stand', 'transaction_code' => 'T-STAND', 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 4.0],
                ], 'links' => []]);
            }

            return new JsonMockResponse(['payment_type' => str_ends_with($url, '?id=web') ? 'ECOM' : 'POS', 'products' => [['name' => 'Sticker', 'price_with_vat' => 4.0, 'quantity' => 1]]]);
        }, 'https://api.sumup.com');

        $transactions = iterator_to_array((new SumUpApiGateway($client, new SumUpPayloadMapper()))->successfulPayments(new SumUpCredentials('sup_sk_test', 'MCODE'), null), false);

        self::assertSame(['T-STAND'], array_column($transactions, 'id'));
    }

    public function testATransactionWithoutTimestampIsReadAsUnreadableAndTheOthersStillAre(): void
    {
        $client = new MockHttpClient(static function (string $method, string $url): MockResponse {
            if (str_contains($url, '/transactions/history?')) {
                return new JsonMockResponse(['items' => [['id' => 'a'], ['id' => 'b']], 'links' => []]);
            }

            return new JsonMockResponse(str_ends_with($url, '?id=a')
                ? ['transaction_code' => 'T1', 'amount' => 4.0, 'products' => []]
                : ['transaction_code' => 'T2', 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 4.0, 'products' => []]);
        }, 'https://api.sumup.com');

        $read = iterator_to_array((new SumUpApiGateway($client, new SumUpPayloadMapper()))->successfulPayments(new SumUpCredentials('sup_sk_test', 'MCODE'), null), false);

        self::assertEquals(new UnreadableSale('T1'), $read[0]);
        self::assertSame('T2', $read[1] instanceof ExternalSale ? $read[1]->id : null);
    }

    public function testATransactionWithABlankTipIsReadAsUnreadableAndTheOthersStillAre(): void
    {
        $client = new MockHttpClient(static function (string $method, string $url): MockResponse {
            if (str_contains($url, '/transactions/history?')) {
                return new JsonMockResponse(['items' => [['id' => 'a'], ['id' => 'b'], ['id' => 'c']], 'links' => []]);
            }

            return new JsonMockResponse(['transaction_code' => 'T'.substr($url, -1), 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 4.0, 'tip_amount' => str_ends_with($url, '?id=b') ? '' : 1.0, 'products' => []]);
        }, 'https://api.sumup.com');

        $read = iterator_to_array((new SumUpApiGateway($client, new SumUpPayloadMapper()))->successfulPayments(new SumUpCredentials('sup_sk_test', 'MCODE'), null), false);

        self::assertCount(3, $read);
        self::assertEquals(new UnreadableSale('Tb'), $read[1]);
        self::assertInstanceOf(ExternalSale::class, $read[0]);
        self::assertInstanceOf(ExternalSale::class, $read[2]);
    }

    public function testHttpErrorsAreReported(): void
    {
        $client = new MockHttpClient(new MockResponse('{"message":"invalid token"}', ['http_code' => 401]), 'https://api.sumup.com');

        $this->expectException(ServiceUnavailable::class);
        iterator_to_array((new SumUpApiGateway($client, new SumUpPayloadMapper()))->successfulPayments(new SumUpCredentials('bad', 'MCODE'), null));
    }

    public function testTheReasonGivenToTheUserRepeatsNeitherTheUrlNorTheAnswer(): void
    {
        $failures = [
            new MockResponse('{"message":"invalid token"}', ['http_code' => 401]),
            new MockResponse('', ['error' => 'connection reset on https://api.sumup.com/v2.1/merchants/MCODE/transactions/history']),
        ];

        foreach ($failures as $failure) {
            $client = new MockHttpClient($failure, 'https://api.sumup.com');
            try {
                iterator_to_array((new SumUpApiGateway($client, new SumUpPayloadMapper()))->successfulPayments(new SumUpCredentials('bad', 'MCODE'), null));
                self::fail('SumUp should be unreachable.');
            } catch (ServiceUnreachable $exception) {
                self::assertSame(['service' => 'SumUp', 'reason' => 'api.sumup.com'], $exception->parameters());
            }
        }
    }
}
