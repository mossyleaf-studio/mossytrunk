<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

final class StockApiTest extends WebTestCase
{
    use SignsInClient;

    public function testTheStockLeftHasAPotentialTurnoverAndRevenue(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client);
        $sticker = self::created($client, '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => $category]);
        $sleeve = self::created($client, '/api/products', ['name' => 'Pochette', 'categoryId' => $category, 'kind' => 'supply']);
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $sticker, 'quantity' => 10, 'totalPaid' => 1_000]);
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $sleeve, 'quantity' => 100, 'totalPaid' => 500]);

        $expected = ['units' => 10, 'turnover' => 4_000, 'stockCost' => 1_000, 'urssaf' => 512, 'revenue' => 2_488];
        $client->jsonRequest('GET', '/api/accounting/stock-potential');
        self::assertSame($expected, self::body($client));
        $client->jsonRequest('GET', "/api/products/$sticker");
        self::assertSame($expected, Json::at(self::body($client), 'product', 'potential'));
    }

    public function testRestockAndCheckStockAfterAnEvent(): void
    {
        $client = self::signedInClient();
        $productId = self::created($client, '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client), 'lowStockThreshold' => 3]);
        $eventId = self::created($client, '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12']);

        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $productId, 'quantity' => 10, 'totalPaid' => 1_000]);
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', "/api/products/$productId/stock");
        $stock = self::body($client);
        self::assertSame(10, Json::at($stock, 0, 'onHand'));
        self::assertSame(100, Json::at($stock, 0, 'lots', 0, 'unitCost'));

        $client->jsonRequest('GET', "/api/events/$eventId/stock-sheet");
        self::assertSame(10, Json::at(self::body($client), 0, 'onHand'));

        $checkId = self::created($client, "/api/events/$eventId/stock-checks", ['items' => [['productId' => $productId, 'counted' => 8]]]);

        $client->jsonRequest('GET', "/api/events/$eventId/stock-checks");
        $check = Json::array(self::body($client), 0);
        self::assertSame(2, $check['unexplainedUnits']);
        self::assertSame(800, $check['missedSales']);

        $client->jsonRequest('POST', '/api/stock-checks/'.$checkId.'/lines/'.Json::string($check, 'lines', 0, 'id').'/dismissal');
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', '/api/products');
        $product = Json::array(self::body($client), 0);
        self::assertSame(8, $product['onHand']);
        self::assertSame(3, $product['lowStockThreshold']);
    }

    public function testAnInventoryOpensTheStockItemsItCountsOrWritesNothing(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Print', ['A4', 'A3']);
        $print = self::created($client, '/api/products', ['name' => 'Print', 'sellingPrice' => 1_500, 'variants' => ['A4', 'A3'], 'categoryId' => $category]);
        $event = self::created($client, '/api/events', ['name' => 'Salon', 'location' => 'Lille', 'startDate' => '2026-07-10', 'endDate' => '2026-07-10']);
        $counted = ['productId' => $print, 'variant' => 'A4', 'counted' => 2];

        foreach ([[[$counted, ['variant' => 'a4'] + $counted], 422], [[$counted, ['productId' => (string) new Ulid()] + $counted], 404], [[$counted, ['variant' => 'A5'] + $counted], 422]] as [$items, $status]) {
            $client->jsonRequest('POST', "/api/events/$event/stock-checks", ['items' => $items]);
            self::assertResponseStatusCodeSame($status);
        }
        $client->jsonRequest('GET', "/api/products/$print/stock");
        self::assertSame([0, 0], array_column(Json::array(self::body($client)), 'onHand'));

        self::created($client, "/api/events/$event/stock-checks", ['items' => [['variant' => 'a4'] + $counted]]);
        $client->jsonRequest('GET', "/api/products/$print/stock");
        self::assertSame('A4', Json::at(self::body($client), 0, 'variant'));
        self::assertSame(2, Json::at(self::body($client), 0, 'onHand'));
        $client->jsonRequest('GET', "/api/events/$event/stock-checks");
        self::assertCount(1, Json::array(self::body($client), 0, 'lines'));
    }

    public function testInvalidRestockIsRejected(): void
    {
        $client = self::signedInClient();
        $productId = self::created($client, '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);

        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $productId, 'quantity' => 0, 'totalPaid' => -1]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['quantity', 'totalPaid'], array_column(Json::array(self::body($client), 'violations'), 'propertyPath'));
    }

    public function testRestockingAVariantOfAProductWithoutVariantsIsRejected(): void
    {
        $client = self::signedInClient();
        $productId = self::created($client, '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);

        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $productId, 'variant' => 'Rouge', 'quantity' => 2, 'totalPaid' => 100]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testNegativeLowStockThresholdIsRejected(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client), 'lowStockThreshold' => -1]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['lowStockThreshold'], array_column(Json::array(self::body($client), 'violations'), 'propertyPath'));
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function created(KernelBrowser $client, string $uri, array $body): string
    {
        $client->jsonRequest('POST', $uri, $body);
        self::assertResponseStatusCodeSame(201);

        return Json::string(self::body($client), 'id');
    }

    /**
     * @return array<mixed>
     */
    private static function body(KernelBrowser $client): array
    {
        return Json::decode((string) $client->getResponse()->getContent());
    }
}
