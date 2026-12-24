<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Presentation\Api;

use App\Integration\Application\StockedProduct;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Profiler\Profile;

final class CataloguePublicationQueryCountTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use SignsInClient;

    public function testPublishingTheCatalogueDoesNotQueryOncePerProduct(): void
    {
        self::mockTime();
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Print', ['A4', 'A3']);
        $this->post($client, '/api/services', ['service' => 'website', 'fields' => ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']]);
        $collection = $this->created($client, '/api/design-collections', ['name' => 'Forêt de mousse']);
        $this->stockPrints($client, $category, $collection, 1);
        $this->queriesOfPublication($client);

        $few = $this->queriesOfPublication($client);
        $this->stockPrints($client, $category, $collection, 3);
        $many = $this->queriesOfPublication($client);

        self::assertGreaterThan(0, $few);
        self::assertSame($few, $many);
        self::assertSame(
            array_fill(0, 4, 'Forêt de mousse'),
            array_map(static fn (StockedProduct $product): ?string => $product->collection?->name, self::getContainer()->get(FakeWebsiteGateway::class)->published()),
        );
    }

    private function stockPrints(KernelBrowser $client, string $category, string $collection, int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $product = $this->created($client, '/api/products', ['name' => uniqid('Print '), 'sellingPrice' => 1_500, 'variants' => ['A4'], 'categoryId' => $category]);
            $this->post($client, '/api/stock/restock', ['productId' => $product, 'variant' => 'A4', 'quantity' => 5, 'totalPaid' => 500]);
            $this->post($client, "/api/products/$product/design", ['collectionId' => $collection]);
        }
    }

    private function queriesOfPublication(KernelBrowser $client): int
    {
        $client->enableProfiler();
        $this->post($client, '/api/services/website/catalogue/publish', []);
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);

        return $collector->getQueryCount();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function created(KernelBrowser $client, string $url, array $payload): string
    {
        $this->post($client, $url, $payload);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(KernelBrowser $client, string $url, array $payload): void
    {
        $client->jsonRequest('POST', $url, $payload);
        self::assertResponseIsSuccessful();
    }
}
