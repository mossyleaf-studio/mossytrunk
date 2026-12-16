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

    private int $plannedEvents = 0;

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

    public function testThePlanningPagesDoNotQueryOncePerPlannedItem(): void
    {
        $client = self::signedInClient();
        $anchor = $this->plannedEvent($client, 'Anchor');
        $urls = ['/api/planning', "/api/events/$anchor/preparation"];

        $this->planItems($client, $anchor, 1);
        $before = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        $this->planItems($client, $anchor, 4);
        $after = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        self::assertSame(array_combine($urls, $before), array_combine($urls, $after));
    }

    private function plannedEvent(KernelBrowser $client, string $name): string
    {
        $day = (new \DateTimeImmutable('2099-01-01'))->modify(\sprintf('+%d days', 3 * $this->plannedEvents++))->format('Y-m-d');
        $client->jsonRequest('POST', '/api/events', ['name' => $name, 'location' => 'Lyon', 'startDate' => $day, 'endDate' => $day]);
        self::assertResponseStatusCodeSame(201);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    private function planItems(KernelBrowser $client, string $anchor, int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $event = 0 === $i ? $anchor : $this->plannedEvent($client, uniqid('Event '));
            $client->jsonRequest('POST', '/api/designs', ['name' => uniqid('Design ')]);
            $design = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
            $client->jsonRequest('POST', '/api/designs/'.$design.'/release', ['day' => null, 'eventId' => $event, 'steps' => [['label' => 'Impression', 'days' => 2]]]);
            self::assertResponseStatusCodeSame(201);
            $client->jsonRequest('POST', '/api/suppliers', ['name' => uniqid('Supplier ')]);
            $supplier = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
            $client->jsonRequest('POST', '/api/restocks', ['supplierId' => $supplier, 'note' => null, 'eventId' => $event, 'leadDays' => 5]);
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
