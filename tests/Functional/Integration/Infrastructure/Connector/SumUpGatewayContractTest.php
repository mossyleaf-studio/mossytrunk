<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Application\ExternalSale;
use App\Integration\Application\UnreadableSale;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Integration\Infrastructure\Connector\SumUp\SumUpApiGateway;
use App\Integration\Infrastructure\Connector\SumUp\SumUpCredentials;
use App\Integration\Infrastructure\Connector\SumUp\SumUpGateway;
use App\Integration\Infrastructure\Connector\SumUp\SumUpPayloadMapper;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SumUpGatewayContractTest extends TestCase
{
    private const string FIXTURE = __DIR__.'/../../../../Fixtures/sumup/transactions.json';

    /**
     * @return iterable<string, array{\Closure(): SumUpGateway}>
     */
    public static function gateways(): iterable
    {
        yield 'the fake' => [static fn (): SumUpGateway => new FakeSumUpGateway(new SumUpPayloadMapper(), self::FIXTURE)];
        yield 'the real gateway' => [static fn (): SumUpGateway => new SumUpApiGateway(self::serving(), new SumUpPayloadMapper())];
    }

    /**
     * @param \Closure(): SumUpGateway $gateway
     */
    #[DataProvider('gateways')]
    public function testTheTerminalPaymentsOfTheFixtureAreReturnedInOrderWithoutTheOnlineOnes(\Closure $gateway): void
    {
        $sales = iterator_to_array($gateway()->successfulPayments(new SumUpCredentials('sup_sk_test', 'MCODE'), null), false);

        self::assertEquals(self::expected(), $sales);
        self::assertSame(['TFAKE0001', 'TFAKE0002', 'TFAKE0003', 'TFAKE0004', 'TFAKE0006'], array_map(static fn (ExternalSale|UnreadableSale $sale): string => $sale instanceof ExternalSale ? $sale->id : '', $sales));
    }

    /**
     * @return list<ExternalSale>
     */
    private static function expected(): array
    {
        $mapper = new SumUpPayloadMapper();

        return array_values(array_map($mapper->sale(...), array_filter(self::items(), static fn (array $item): bool => !$mapper->paidOnline($item))));
    }

    private static function serving(): MockHttpClient
    {
        $byId = [];
        foreach (self::items() as $item) {
            $byId[Json::string($item, 'id')] = $item;
        }

        return new MockHttpClient(static function (string $method, string $url) use ($byId): MockResponse {
            if (str_contains($url, '/transactions/history?')) {
                return new JsonMockResponse(['items' => array_values($byId), 'links' => []]);
            }
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

            return new JsonMockResponse($byId[Json::string($query, 'id')] ?? throw new \LogicException('Unexpected SumUp request '.$url));
        }, 'https://api.sumup.com');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(): array
    {
        return Json::objects(Json::decode((string) file_get_contents(self::FIXTURE)), 'items');
    }
}
