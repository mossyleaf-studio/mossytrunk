<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class NumericOverflowTest extends WebTestCase
{
    use SignsInClient;

    private const int MAX = 2_147_483_647;

    public function testADollarPriceTooLargeOnceInEurosIsRefusedAndNothingIsSaved(): void
    {
        $client = self::signedInClient();
        $supplier = $this->create($client, '/api/suppliers', ['name' => 'Imprimerie']);
        $print = $this->product($client, 500);
        $order = $this->create($client, '/api/supplier-orders', ['supplierId' => $supplier, 'orderedOn' => '2026-09-01', 'currency' => 'USD', 'exchangeRate' => 1_000, 'lines' => [['productId' => $print, 'quantity' => 1, 'totalPrice' => self::MAX]]]);
        $lines = Json::array($this->read($client, "/api/supplier-orders/$order"), 'lines');

        $client->jsonRequest('POST', "/api/supplier-orders/$order/reception", ['lines' => [['lineId' => Json::string(Json::array($lines, 0), 'id'), 'received' => 1]]]);

        $this->assertOutOfRange($client);
        self::assertSame('ordered', Json::string($this->read($client, "/api/supplier-orders/$order"), 'status'));
    }

    public function testMergingSupplierOrdersPastWhatAColumnHoldsIsRefused(): void
    {
        $client = self::signedInClient();
        $supplier = $this->create($client, '/api/suppliers', ['name' => 'Imprimerie']);
        $print = $this->product($client, 500);
        $order = ['supplierId' => $supplier, 'orderedOn' => '2026-09-01', 'discount' => self::MAX, 'lines' => [['productId' => $print, 'quantity' => 1, 'totalPrice' => self::MAX]]];
        $first = $this->create($client, '/api/supplier-orders', $order);
        $second = $this->create($client, '/api/supplier-orders', $order);

        $client->jsonRequest('POST', "/api/supplier-orders/$first/merge", ['orderId' => $second]);

        $this->assertOutOfRange($client);
        self::assertCount(2, $this->read($client, '/api/supplier-orders'));
    }

    public function testACountValuingASurplusTooLargeIsRefused(): void
    {
        $client = self::signedInClient();
        $event = $this->create($client, '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12']);
        $print = $this->product($client, 500);
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $print, 'quantity' => 1, 'totalPaid' => self::MAX]);
        self::assertResponseIsSuccessful();

        $client->jsonRequest('POST', "/api/events/$event/stock-checks", ['items' => [['productId' => $print, 'counted' => 10]]]);

        $this->assertOutOfRange($client);
        self::assertSame([], $this->read($client, "/api/events/$event/stock-checks"));
    }

    public function testABatchPriceDerivedPastWhatAColumnHoldsIsRefused(): void
    {
        $client = self::signedInClient();
        $print = $this->product($client, self::MAX);
        $channel = $this->create($client, '/api/sales-channels', ['name' => 'Boutique']);

        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$print], 'channelPrice' => ['channelId' => $channel, 'mode' => 'derived', 'adjustment' => 100, 'adjustmentUnit' => 'percent']], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        $this->assertOutOfRange($client, 'Un montant ou une quantité dépasse la valeur maximale : rien n’a été enregistré.');
    }

    private function assertOutOfRange(KernelBrowser $client, string $detail = 'An amount or a quantity is above the largest value: nothing was saved.'): void
    {
        self::assertResponseStatusCodeSame(422, (string) $client->getResponse()->getContent());
        self::assertSame($detail, Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }

    private function product(KernelBrowser $client, int $price): string
    {
        return $this->create($client, '/api/products', ['name' => 'Print', 'sellingPrice' => $price, 'categoryId' => CategoriesApi::create($client)]);
    }

    /**
     * @return array<mixed>
     */
    private function read(KernelBrowser $client, string $url): array
    {
        $client->jsonRequest('GET', $url);

        return Json::decode((string) $client->getResponse()->getContent());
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
