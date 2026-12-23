<?php

declare(strict_types=1);

namespace App\Tests\Functional\Purchasing\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SupplierOrderApiTest extends WebTestCase
{
    use SignsInClient;

    public function testOrderThenReceive(): void
    {
        $client = self::signedInClient();
        $supplierId = self::created($client, '/api/suppliers', ['name' => 'Imprimerie du Lac', 'contact' => 'lac@example.test']);
        $productId = self::created($client, '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);

        $orderId = self::created($client, '/api/supplier-orders', ['supplierId' => $supplierId, 'orderedOn' => '2026-09-01', 'lines' => [['productId' => $productId, 'quantity' => 100, 'totalPrice' => 2_000]]]);

        $client->jsonRequest('GET', "/api/supplier-orders/$orderId");
        $order = self::body($client);
        self::assertSame('ordered', $order['status']);
        self::assertSame('Imprimerie du Lac', Json::at($order, 'supplier', 'name'));

        $client->jsonRequest('POST', "/api/supplier-orders/$orderId/reception", ['lines' => [['lineId' => Json::string($order, 'lines', 0, 'id'), 'received' => 80]]]);
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', '/api/supplier-orders');
        self::assertSame(25, Json::at(self::body($client), 0, 'lines', 0, 'unitCost'));

        $client->jsonRequest('DELETE', "/api/supplier-orders/$orderId");
        self::assertResponseStatusCodeSame(422);
    }

    public function testInvalidOrderIsRejected(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/supplier-orders', ['supplierId' => '', 'orderedOn' => 'demain', 'lines' => []]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['supplierId', 'orderedOn', 'lines'], array_column(Json::array(self::body($client), 'violations'), 'propertyPath'));
    }

    public function testTheSupplierReferenceIsKeptAndRevised(): void
    {
        $client = self::signedInClient();
        $supplierId = self::created($client, '/api/suppliers', ['name' => 'Imprimerie du Lac']);
        $productId = self::created($client, '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);
        $order = ['supplierId' => $supplierId, 'orderedOn' => '2026-09-01', 'lines' => [['productId' => $productId, 'quantity' => 10, 'totalPrice' => 200]]];

        $orderId = self::created($client, '/api/supplier-orders', [...$order, 'supplierReference' => ' CMD-4521 ']);
        $client->jsonRequest('GET', "/api/supplier-orders/$orderId");
        self::assertSame('CMD-4521', Json::string(self::body($client), 'supplierReference'));

        $client->jsonRequest('PUT', "/api/supplier-orders/$orderId", [...$order, 'supplierReference' => null]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', "/api/supplier-orders/$orderId");
        self::assertNull(Json::at(self::body($client), 'supplierReference'));
    }

    public function testTheGroupOfALineIsSavedAndReturnedAndCannotExceedOneHundredCharacters(): void
    {
        $client = self::signedInClient();
        $supplierId = self::created($client, '/api/suppliers', ['name' => 'Imprimerie du Lac']);
        $productId = self::created($client, '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);
        $order = static fn (string $group): array => ['supplierId' => $supplierId, 'orderedOn' => '2026-09-01', 'lines' => [['productId' => $productId, 'quantity' => 10, 'totalPrice' => 200, 'group' => $group]]];

        $orderId = self::created($client, '/api/supplier-orders', $order(' Faune '));
        $client->jsonRequest('GET', "/api/supplier-orders/$orderId");
        self::assertSame('Faune', Json::string(self::body($client), 'lines', 0, 'group'));

        $client->jsonRequest('PUT', "/api/supplier-orders/$orderId", $order(str_repeat('x', 101)));
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('PUT', "/api/supplier-orders/$orderId", $order(str_repeat('x', 100)));
        self::assertResponseStatusCodeSame(204);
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
