<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\CountsQueries;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProductChoicesCostTest extends WebTestCase
{
    use CountsQueries;
    use SignsInClient;

    public function testNeitherQueriesNorLoadedEntitiesGrowWithTheCatalogue(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Print', ['A4', 'A3']);
        $client->jsonRequest('GET', '/api/sales-channels');
        $channel = Json::string(Json::decode((string) $client->getResponse()->getContent()), 0, 'id');
        $url = '/api/products/choices';

        $this->newDesignedPrint($client, $category, $channel);
        $before = [$this->queriesOf($client, $url), $this->managedEntitiesOf($client, $url)];

        for ($i = 0; $i < 4; ++$i) {
            $this->newDesignedPrint($client, $category, $channel);
        }

        self::assertSame($before, [$this->queriesOf($client, $url), $this->managedEntitiesOf($client, $url)]);
    }

    private function newDesignedPrint(KernelBrowser $client, string $category, string $channel): void
    {
        $product = $this->created($client, '/api/products', ['name' => uniqid('Print '), 'sellingPrice' => 1_500, 'variants' => ['A4', 'A3'], 'categoryId' => $category]);
        $client->jsonRequest('PUT', "/api/products/$product/channel-prices/$channel", ['price' => 1_800, 'format' => 'A4']);
        self::assertResponseIsSuccessful();
        $collection = $this->created($client, '/api/design-collections', ['name' => uniqid('Collection ')]);
        $client->jsonRequest('POST', "/api/products/$product/design", ['collectionId' => $collection]);
        self::assertResponseIsSuccessful();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function created(KernelBrowser $client, string $url, array $payload): string
    {
        $client->jsonRequest('POST', $url, $payload);
        self::assertResponseStatusCodeSame(201);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }
}
