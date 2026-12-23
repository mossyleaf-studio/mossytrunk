<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FormatPriceApiTest extends WebTestCase
{
    use SignsInClient;

    public function testFormatPricesAreSentAndReadByTheApi(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print', 'variants' => ['A4', 'A3'], 'usualPrices' => ['A4' => 500]]);
        $category = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('PUT', "/api/categories/$category", ['name' => 'Print', 'color' => '#5b7f3a', 'variants' => ['A4', 'A3'], 'usualPrices' => ['A4' => 500, 'A3' => 900]]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/categories');
        self::assertSame(['A4' => 500, 'A3' => 900], Json::at(Json::decode((string) $client->getResponse()->getContent()), 0, 'usualPrices'));
        $client->jsonRequest('POST', '/api/sales-channels', ['name' => 'Stand', 'kind' => 'market']);
        $channel = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        $client->jsonRequest('POST', '/api/products', ['name' => 'Forêt', 'categoryId' => $category, 'variants' => ['A4', 'A3'], 'formatPrices' => ['A3' => 1_200], 'channelPrices' => [['channelId' => $channel, 'format' => 'A3', 'price' => 1_300]]]);
        self::assertResponseStatusCodeSame(201);
        $client->jsonRequest('POST', '/api/products', ['name' => 'Lune', 'categoryId' => $category, 'variants' => ['A4', 'A3'], 'formatPrices' => ['A4' => 500, 'A3' => null]]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('formatPrices[A3]', (string) $client->getResponse()->getContent());
        self::assertMatchesRegularExpression('/The selling price is required|Le prix de vente est obligatoire/', (string) json_encode(Json::decode((string) $client->getResponse()->getContent()), \JSON_UNESCAPED_UNICODE));
        $client->jsonRequest('GET', '/api/products');
        $id = Json::string(Json::array(Json::decode((string) $client->getResponse()->getContent()), 0), 'id');
        $client->jsonRequest('POST', "/api/products/$id/prices", ['price' => 400, 'since' => '2020-01-01', 'format' => 'A4']);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('PUT', "/api/products/$id/channel-prices/$channel", ['price' => 550, 'format' => 'A4']);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'sellingPrice' => 1_000, 'priceFormat' => 'A3']);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('PUT', "/api/products/$id", ['name' => 'Forêt', 'categoryId' => $category, 'variants' => ['A4', 'A3'], 'formatPrices' => ['A4' => 600], 'lowStockThreshold' => 10]);
        self::assertResponseIsSuccessful();

        $client->jsonRequest('GET', '/api/products');
        $formats = Json::array(Json::array(Json::decode((string) $client->getResponse()->getContent()), 0), 'formats');
        self::assertSame([
            ['name' => 'A4', 'price' => 600, 'channelPrices' => [$channel => 550]],
            ['name' => 'A3', 'price' => 1_000, 'channelPrices' => [$channel => 1_300]],
        ], $formats);
    }
}
