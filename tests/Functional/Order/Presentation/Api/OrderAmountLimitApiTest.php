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

    public function testAnAbsurdQuantityIsReportedOnItsLine(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/orders', ['placedAt' => '2026-07-10T15:30', 'lines' => [['productId' => (string) new Ulid(), 'quantity' => 1_000_001]]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('lines[0].quantity', Json::at(Json::decode((string) $client->getResponse()->getContent()), 'violations', 0, 'propertyPath'));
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
