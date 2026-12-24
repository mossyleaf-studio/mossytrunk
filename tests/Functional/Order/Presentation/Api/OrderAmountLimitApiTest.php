<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

final class OrderAmountLimitApiTest extends WebTestCase
{
    use SignsInClient;

    public function testAnOrderWhoseAmountsDoNotFitIsRefusedAndNothingIsSaved(): void
    {
        $client = self::signedInClient();
        $this->create($client, '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12']);
        $category = CategoriesApi::create($client);
        $print = $this->create($client, '/api/products', ['name' => 'Print', 'sellingPrice' => 1_234_500, 'categoryId' => $category]);
        $mural = $this->create($client, '/api/products', ['name' => 'Fresque', 'sellingPrice' => 2_147_483_647, 'categoryId' => $category]);

        $client->jsonRequest('POST', '/api/orders', ['placedAt' => '2026-07-10T15:30', 'lines' => [['productId' => $print, 'quantity' => 9_999]]]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringStartsWith('The order amounts exceed', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
        $client->jsonRequest('GET', '/api/orders');
        self::assertSame([], Json::decode((string) $client->getResponse()->getContent()));

        $order = $this->create($client, '/api/orders', ['placedAt' => '2026-07-10T15:30', 'lines' => [['productId' => $mural, 'quantity' => 1]]]);
        $client->jsonRequest('PUT', "/api/orders/$order/postage", ['postage' => 2_147_483_648]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testAnOverLimitOrderWithADiscountIsRefused(): void
    {
        $client = self::signedInClient();
        $this->create($client, '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12']);
        $print = $this->create($client, '/api/products', ['name' => 'Print', 'sellingPrice' => 1_234_500, 'categoryId' => CategoriesApi::create($client)]);
        $gift = $this->create($client, '/api/discount-rules', ['name' => 'Cadeau', 'manual' => true, 'conditions' => [], 'action' => ['kind' => 'percentOff', 'value' => 10_000]]);

        $client->jsonRequest('POST', '/api/orders', ['placedAt' => '2026-07-10T15:30', 'lines' => [['productId' => $print, 'quantity' => 9_999]], 'discountRuleIds' => [$gift]]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAQuantityOverAMillionIsReportedOnItsLine(): void
    {
        $client = self::signedInClient();
        $line = static fn (int $quantity): array => ['placedAt' => '2026-07-10T15:30', 'lines' => [['productId' => 'nope', 'quantity' => $quantity]]];
        $supply = static fn (int $quantity): array => ['orderIds' => [(string) new Ulid()], 'supplies' => [['supplyId' => 'nope', 'quantity' => $quantity]]];

        self::assertSame(['lines[0].productId'], $this->violations($client, '/api/orders', $line(1_000_000)));
        self::assertEqualsCanonicalizing(['lines[0].productId', 'lines[0].quantity'], $this->violations($client, '/api/orders', $line(1_000_001)));
        self::assertSame(['supplies[0].supplyId'], $this->violations($client, '/api/orders/supplies', $supply(1_000_000)));
        self::assertEqualsCanonicalizing(['supplies[0].supplyId', 'supplies[0].quantity'], $this->violations($client, '/api/orders/supplies', $supply(1_000_001)));
    }

    public function testAMarginBelowWhatAColumnHoldsIsReadInTheListAndTheExport(): void
    {
        $client = self::signedInClient();
        $this->create($client, '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12']);
        $print = $this->create($client, '/api/products', ['name' => 'Print', 'sellingPrice' => 100, 'categoryId' => CategoriesApi::create($client)]);
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $print, 'quantity' => 1, 'totalPaid' => 200]);
        $order = $this->create($client, '/api/orders', ['placedAt' => '2026-07-10T15:30', 'lines' => [['productId' => $print, 'quantity' => 1]]]);
        $client->jsonRequest('PUT', "/api/orders/$order/postage", ['postage' => 2_147_483_647]);
        self::assertResponseIsSuccessful();

        $client->jsonRequest('GET', '/api/orders');
        self::assertResponseIsSuccessful();
        self::assertSame([-2_147_483_747], array_column(Json::decode((string) $client->getResponse()->getContent()), 'profit'));

        $client->jsonRequest('GET', '/api/accounting/orders.csv?from=2026-07-01&to=2026-07-31', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('-21474837,47', (string) $client->getInternalResponse()->getContent());
    }

    public function testAMillionDiscountedUnitsArePreviewedAndSavedWithinTwoSeconds(): void
    {
        $client = self::signedInClient();
        $this->create($client, '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12']);
        $category = CategoriesApi::create($client, 'Stickers');
        $sticker = $this->create($client, '/api/products', ['name' => 'Brume', 'sellingPrice' => 400, 'categoryId' => $category]);
        foreach ([['3 stickers', 3, 1_000], ['7 stickers', 7, 2_000]] as [$name, $quantity, $price]) {
            $this->create($client, '/api/discount-rules', ['name' => $name, 'conditions' => [['quantity' => $quantity, 'targets' => [['kind' => 'category', 'id' => $category]]]], 'action' => ['kind' => 'fixedPrice', 'value' => $price]]);
        }
        $order = ['placedAt' => '2026-07-10T15:30', 'lines' => [['productId' => $sticker, 'quantity' => 1_000_000]]];

        foreach (['/api/orders/preview' => 200, '/api/orders' => 201] as $url => $status) {
            $startedAt = hrtime(true);
            $client->jsonRequest('POST', $url, $order);

            self::assertLessThan(2.0, (hrtime(true) - $startedAt) / 1e9, $url);
            self::assertResponseStatusCodeSame($status, (string) $client->getResponse()->getContent());
        }

        $client->jsonRequest('GET', '/api/orders');
        self::assertSame([285_714_400], array_column(Json::decode((string) $client->getResponse()->getContent()), 'total'));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private function violations(KernelBrowser $client, string $url, array $body): array
    {
        $client->jsonRequest('POST', $url, $body);
        self::assertResponseStatusCodeSame(422);

        return array_column(Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations'), 'propertyPath');
    }

    /**
     * @param array<string, mixed> $body
     */
    private function create(KernelBrowser $client, string $url, array $body): string
    {
        $client->jsonRequest('POST', $url, $body);
        self::assertResponseStatusCodeSame(201, (string) $client->getResponse()->getContent());

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }
}
