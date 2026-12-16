<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Tests\Support\Json;
use App\Tests\Support\ProductTypesApi;
use App\Tests\Support\SignsInClient;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;

final class QueryCountTest extends WebTestCase
{
    use SignsInClient;

    public function testListsAndReportsDoNotQueryOncePerOrderOrProduct(): void
    {
        $client = self::signedInClient();
        $type = ProductTypesApi::create($client);
        $client->jsonRequest('POST', '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12']);
        $event = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $urls = ['/api/dashboard', '/api/events', "/api/events/$event/report", '/api/products', '/api/orders', '/api/reports/products?period=2026', '/api/reports/products/analysis?period=2026', '/api/accounting/stock-potential'];

        $this->sellNewProducts($client, $type, 1);
        $before = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        $this->sellNewProducts($client, $type, 4);
        $after = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        self::assertSame(array_combine($urls, $before), array_combine($urls, $after));
    }

    public function testProductPageDoesNotQueryOncePerStockCheck(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'typeId' => ProductTypesApi::create($client)]);
        $product = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $product, 'quantity' => 10, 'totalPaid' => 1_000]);

        $this->loseOneAtNewEvents($client, $product, 1, 0);
        $before = $this->queriesOf($client, "/api/products/$product");

        $this->loseOneAtNewEvents($client, $product, 3, 1);
        $after = $this->queriesOf($client, "/api/products/$product");

        self::assertSame($before, $after);
    }

    public function testDiscountRulesDoNotQueryOncePerRule(): void
    {
        $client = self::signedInClient();
        $type = ProductTypesApi::create($client, 'Print', ['A4']);
        $collection = $this->post($client, '/api/design-collections', ['name' => 'Eevee']);
        $products = array_map(fn (int $i): string => $this->post($client, '/api/products', ['name' => "Print $i", 'sellingPrice' => 1_500, 'variants' => ['A4'], 'typeId' => $type]), [1, 2, 3, 4]);

        $this->post($client, '/api/discount-rules', $this->rule('Lot 0', [['kind' => 'product', 'id' => $products[0]], ['kind' => 'type', 'id' => $type, 'collectionId' => $collection]]));
        $before = $this->queriesOf($client, '/api/discount-rules');

        foreach ([1, 2, 3] as $i) {
            $this->post($client, '/api/discount-rules', $this->rule("Lot $i", [['kind' => 'product', 'id' => $products[$i]], ['kind' => 'type', 'id' => $type, 'variant' => 'A4']]));
        }
        $after = $this->queriesOf($client, '/api/discount-rules');

        self::assertSame($before, $after);
    }

    /**
     * @param list<array<string, string>> $targets
     *
     * @return array<string, mixed>
     */
    private function rule(string $name, array $targets): array
    {
        return ['name' => $name, 'conditions' => [['quantity' => 1, 'targets' => $targets]], 'action' => ['kind' => 'amountOff', 'value' => 100]];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(KernelBrowser $client, string $url, array $payload): string
    {
        $client->jsonRequest('POST', $url, $payload);
        self::assertResponseStatusCodeSame(201);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    private function loseOneAtNewEvents(KernelBrowser $client, string $product, int $count, int $alreadyLost): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $lost = $alreadyLost + $i + 1;
            $client->jsonRequest('POST', '/api/events', ['name' => "Event $lost", 'location' => 'Lille', 'startDate' => \sprintf('2026-07-%02d', $lost), 'endDate' => \sprintf('2026-07-%02d', $lost)]);
            $event = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
            $client->jsonRequest('POST', "/api/events/$event/stock-checks", ['items' => [['productId' => $product, 'counted' => 10 - $lost]]]);
            self::assertResponseStatusCodeSame(201);
        }
    }

    private function sellNewProducts(KernelBrowser $client, string $type, int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $client->jsonRequest('POST', '/api/products', ['name' => uniqid('Print '), 'sellingPrice' => 1_500, 'typeId' => $type]);
            $product = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
            $client->jsonRequest('PUT', "/api/products/$product/channel-prices/".$this->mainChannel($client), ['price' => 1_600]);
            $client->jsonRequest('POST', '/api/orders', ['placedAt' => \sprintf('2026-07-10T1%d:00', $i), 'lines' => [['productId' => $product, 'variant' => null, 'quantity' => 1]]]);
            self::assertResponseStatusCodeSame(201);
        }
    }

    private function mainChannel(KernelBrowser $client): string
    {
        $client->jsonRequest('GET', '/api/sales-channels');

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 0, 'id');
    }

    private function queriesOf(KernelBrowser $client, string $url): int
    {
        $client->enableProfiler();
        $client->jsonRequest('GET', $url);
        self::assertResponseIsSuccessful();
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);

        return $collector->getQueryCount();
    }
}
