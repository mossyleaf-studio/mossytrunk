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

    public function testProductPageAndOrdersCsvDoNotQueryOncePerEvent(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'typeId' => ProductTypesApi::create($client)]);
        $product = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $product, 'quantity' => 10, 'totalPaid' => 1_000]);
        $urls = ["/api/products/$product", '/api/accounting/orders.csv?from=2026-07-01&to=2026-07-31'];

        $this->sellAtNewEvents($client, $product, 1, 0);
        $before = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        $this->sellAtNewEvents($client, $product, 3, 1);
        $after = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        self::assertSame(array_combine($urls, $before), array_combine($urls, $after));
    }

    private function sellAtNewEvents(KernelBrowser $client, string $product, int $count, int $alreadySold): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $day = $alreadySold + $i + 1;
            $client->jsonRequest('POST', '/api/events', ['name' => "Event $day", 'location' => 'Lille', 'startDate' => \sprintf('2026-07-%02d', $day), 'endDate' => \sprintf('2026-07-%02d', $day)]);
            $client->jsonRequest('POST', '/api/orders', ['placedAt' => \sprintf('2026-07-%02dT12:00', $day), 'lines' => [['productId' => $product, 'variant' => null, 'quantity' => 1]]]);
            self::assertResponseStatusCodeSame(201);
        }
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
