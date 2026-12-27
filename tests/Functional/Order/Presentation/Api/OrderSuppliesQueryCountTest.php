<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\CountsQueries;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OrderSuppliesQueryCountTest extends WebTestCase
{
    use CountsQueries;
    use SignsInClient;

    public function testAddingSuppliesReadsTheStockChecksOncePerEvent(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client);
        $sticker = $this->post($client, '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => $category]);
        $sleeve = $this->post($client, '/api/products', ['name' => 'Pochette', 'categoryId' => $category, 'kind' => 'supply']);
        $channel = $this->post($client, '/api/sales-channels', ['name' => 'Cadeaux', 'kind' => 'direct']);
        $client->jsonRequest('PUT', "/api/sales-channels/$channel/supplies", ['supplyIds' => [$sleeve]]);
        [$first, $second] = array_map(fn (string $day): string => $this->post($client, '/api/events', ['name' => "Salon $day", 'location' => 'Lille', 'startDate' => $day, 'endDate' => $day]), ['2026-07-10', '2026-07-11']);
        $order = fn (?string $event, string $day = '2026-07-10'): string => $this->post($client, '/api/orders', ['placedAt' => "{$day}T12:00", 'channelId' => $channel, 'eventId' => $event, 'lines' => [['productId' => $sticker, 'quantity' => 1]]]);
        $sameEvent = [$order($first), $order($first), $order($first)];
        $mixed = [...$sameEvent, $order($second, '2026-07-11'), $order($second, '2026-07-11'), $order(null)];

        $reads = array_map(fn (array $orders): int => $this->stockCheckReadsOfSupplies($client, $orders, $sleeve), [[$sameEvent[0]], $sameEvent, $mixed]);

        self::assertSame([1, 1, 2], $reads);
    }

    /**
     * @param list<string> $orders
     */
    private function stockCheckReadsOfSupplies(KernelBrowser $client, array $orders, string $supply): int
    {
        $client->enableProfiler();
        $client->jsonRequest('POST', '/api/orders/supplies', ['orderIds' => $orders, 'supplies' => [['supplyId' => $supply, 'quantity' => 1]]]);
        self::assertResponseIsSuccessful();

        return $this->readsOf($client, 'stock_check');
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
}
