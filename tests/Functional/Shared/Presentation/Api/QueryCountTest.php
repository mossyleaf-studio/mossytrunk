<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Api;

use App\Integration\Application\StockedProduct;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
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
        $category = CategoriesApi::create($client);
        $client->jsonRequest('POST', '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12']);
        $event = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $urls = ['/api/dashboard', '/api/events', "/api/events/$event/report", '/api/products', '/api/orders', '/api/reports/products?period=2026', '/api/reports/products/analysis?period=2026', '/api/accounting/stock-potential'];

        $this->sellNewProducts($client, $category, 1);
        $before = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        $this->sellNewProducts($client, $category, 4);
        $after = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        self::assertSame(array_combine($urls, $before), array_combine($urls, $after));
    }

    public function testProductPageDoesNotQueryOncePerStockCheck(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);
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
        $client->jsonRequest('POST', '/api/products', ['name' => 'Sticker', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);
        $product = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $product, 'quantity' => 10, 'totalPaid' => 1_000]);
        $urls = ["/api/products/$product", '/api/accounting/orders.csv?from=2026-07-01&to=2026-07-31'];

        $this->sellAtNewEvents($client, $product, 1, 0);
        $before = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        $this->sellAtNewEvents($client, $product, 3, 1);
        $after = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        self::assertSame(array_combine($urls, $before), array_combine($urls, $after));
    }

    public function testBatchUpdateDoesNotQueryOncePerProduct(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Print', ['A4', 'A3']);

        $few = $this->newPrints($client, $category, 2);
        $queriesForFew = $this->readsOfBatch($client, $few);
        $many = $this->newPrints($client, $category, 6);
        $queriesForMany = $this->readsOfBatch($client, $many);

        self::assertSame($queriesForFew, $queriesForMany);
    }

    public function testPublishingTheCatalogueDoesNotQueryOncePerProduct(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Print', ['A4', 'A3']);
        $client->jsonRequest('POST', '/api/services', ['service' => 'website', 'fields' => ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']]);
        self::assertResponseStatusCodeSame(201);
        $collection = $this->post($client, '/api/design-collections', ['name' => 'Forêt de mousse']);
        $format = $this->post($client, '/api/formats', ['name' => 'Affiche', 'categoryId' => $category, 'sellingPrice' => 1_500, 'variants' => ['A4']]);
        $collect = static function (string $product) use ($client, $format, $collection): void {
            $client->jsonRequest('POST', "/api/products/$product/design", ['formatId' => $format, 'collectionId' => $collection]);
            self::assertResponseStatusCodeSame(201);
        };
        array_map($collect, $this->newPrints($client, $category, 1));
        $this->queriesOfPublication($client);

        $few = $this->queriesOfPublication($client);
        array_map($collect, $this->newPrints($client, $category, 3));
        $many = $this->queriesOfPublication($client);

        self::assertGreaterThan(0, $few);
        self::assertSame($few, $many);
        self::assertSame(
            array_fill(0, 4, 'Forêt de mousse'),
            array_map(static fn (StockedProduct $product): ?string => $product->collection?->name, self::getContainer()->get(FakeWebsiteGateway::class)->published()),
        );
    }

    private function queriesOfPublication(KernelBrowser $client): int
    {
        $client->enableProfiler();
        $client->jsonRequest('POST', '/api/services/website/catalogue/publish');
        self::assertResponseIsSuccessful();
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);

        return $collector->getQueryCount();
    }

    /**
     * @return list<string>
     */
    private function newPrints(KernelBrowser $client, string $category, int $count): array
    {
        return array_map(function (int $i) use ($client, $category): string {
            $client->jsonRequest('POST', '/api/products', ['name' => uniqid('Print '), 'sellingPrice' => 1_500, 'variants' => ['A4'], 'categoryId' => $category]);
            $product = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
            $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $product, 'variant' => 'A4', 'quantity' => 5, 'totalPaid' => 500 + $i]);

            return $product;
        }, range(1, $count));
    }

    /**
     * @param list<string> $products
     */
    private function readsOfBatch(KernelBrowser $client, array $products): int
    {
        $client->enableProfiler();
        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => $products, 'sellingPrice' => 1_700, 'lowStockThreshold' => 3, 'addVariants' => ['A3'], 'removeVariants' => ['A4']]);
        self::assertResponseIsSuccessful();
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);

        $reads = 0;
        foreach ($collector->getQueries() as $queries) {
            foreach (\is_array($queries) ? $queries : [] as $query) {
                $sql = \is_array($query) ? ($query['sql'] ?? null) : null;
                $reads += \is_string($sql) && str_starts_with(strtoupper(ltrim($sql)), 'SELECT') ? 1 : 0;
            }
        }

        return $reads;
    }

    public function testRestockingDoesNotQueryOncePerOrderOfTheProduct(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client);
        $few = $this->post($client, '/api/products', ['name' => 'Few', 'sellingPrice' => 400, 'categoryId' => $category]);
        $many = $this->post($client, '/api/products', ['name' => 'Many', 'sellingPrice' => 400, 'categoryId' => $category]);
        $this->post($client, '/api/events', ['name' => 'Salon', 'location' => 'Lille', 'startDate' => '2026-07-01', 'endDate' => '2026-07-01']);
        $this->sellCosted($client, $few, 1);
        $this->sellCosted($client, $many, 4);

        $before = $this->queriesOfRestock($client, $few);
        $after = $this->queriesOfRestock($client, $many);

        self::assertSame($before, $after);
    }

    private function sellCosted(KernelBrowser $client, string $product, int $count): void
    {
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $product, 'quantity' => 10, 'totalPaid' => 1_000]);
        for ($i = 0; $i < $count; ++$i) {
            $client->jsonRequest('POST', '/api/orders', ['placedAt' => '2026-07-01T12:00', 'lines' => [['productId' => $product, 'variant' => null, 'quantity' => 1]]]);
            self::assertResponseStatusCodeSame(201);
        }
    }

    private function queriesOfRestock(KernelBrowser $client, string $product): int
    {
        $client->enableProfiler();
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $product, 'quantity' => 10, 'totalPaid' => 1_000]);
        self::assertResponseIsSuccessful();
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);

        return $collector->getQueryCount();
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

    public function testDiscountRulesDoNotQueryOncePerRule(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Print', ['A4', 'A3']);
        $collection = $this->post($client, '/api/design-collections', ['name' => 'Eevee']);
        $products = array_map(fn (int $i): string => $this->post($client, '/api/products', ['name' => "Print $i", 'sellingPrice' => 1_500, 'variants' => ['A4'], 'categoryId' => $category]), [1, 2, 3, 4]);

        $this->post($client, '/api/discount-rules', $this->rule('Lot 0', [['kind' => 'product', 'id' => $products[0]], ['kind' => 'category', 'id' => $category, 'collectionId' => $collection]]));
        $before = $this->queriesOf($client, '/api/discount-rules');

        foreach ([1, 2, 3] as $i) {
            $this->post($client, '/api/discount-rules', $this->rule("Lot $i", [['kind' => 'product', 'id' => $products[$i]], ['kind' => 'category', 'id' => $category, 'variant' => 'A4']]));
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

    public function testThePlanningDoesNotQueryOncePerDesignOfACollection(): void
    {
        $client = self::signedInClient();

        $this->planCollections($client, 1, 1);
        $before = $this->queriesOf($client, '/api/planning');

        $this->planCollections($client, 3, 3);
        $after = $this->queriesOf($client, '/api/planning');

        self::assertSame($before, $after);
    }

    public function testTheSettingsPageDoesNotQueryOncePerArticle(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Print', ['A4', 'A3']);
        $client->jsonRequest('POST', '/api/services', ['service' => 'website', 'fields' => ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']]);
        self::assertResponseStatusCodeSame(201);
        $client->jsonRequest('POST', '/api/services/website/import');
        self::assertResponseIsSuccessful();
        $first = $this->newPrints($client, $category, 1)[0];
        $client->jsonRequest('GET', '/api/services/website/items');
        $item = Json::string(Json::decode((string) $client->getResponse()->getContent()), 0, 'id');
        $client->jsonRequest('PUT', "/api/services/website/items/$item", ['lines' => [['productId' => $first, 'variant' => 'A4', 'quantity' => 1]]]);
        self::assertResponseIsSuccessful();
        $this->queriesOf($client, '/settings');
        $before = [$this->queriesOf($client, '/settings'), $this->managedEntitiesOf($client, '/api/services/website/items')];

        $this->newPrints($client, $category, 4);
        $after = [$this->queriesOf($client, '/settings'), $this->managedEntitiesOf($client, '/api/services/website/items')];

        self::assertSame($before, $after);
    }

    public function testReceivingASupplierOrderDoesNotQueryOncePerLine(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Print', ['A4', 'A3']);
        $supplier = $this->post($client, '/api/suppliers', ['name' => 'Imprimerie']);
        $this->post($client, '/api/events', ['name' => 'Salon', 'location' => 'Lille', 'startDate' => '2026-07-10', 'endDate' => '2026-07-10']);

        $few = $this->productAndStockReadsOfReception($client, $supplier, $this->soldUncostedPrints($client, $category, 1));
        $many = $this->productAndStockReadsOfReception($client, $supplier, $this->soldUncostedPrints($client, $category, 4));

        self::assertSame($few, $many);
    }

    /**
     * @return list<string>
     */
    private function soldUncostedPrints(KernelBrowser $client, string $category, int $count): array
    {
        return array_map(function (int $i) use ($client, $category): string {
            $client->jsonRequest('POST', '/api/products', ['name' => uniqid('Print '), 'sellingPrice' => 1_500, 'variants' => ['A4'], 'categoryId' => $category]);
            $product = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
            $client->jsonRequest('POST', '/api/orders', ['placedAt' => \sprintf('2026-07-10T1%d:00', $i), 'lines' => [['productId' => $product, 'variant' => 'A4', 'quantity' => 1]]]);
            self::assertResponseStatusCodeSame(201);

            return $product;
        }, range(1, $count));
    }

    /**
     * @param list<string> $products
     */
    private function productAndStockReadsOfReception(KernelBrowser $client, string $supplier, array $products): int
    {
        $lines = array_map(static fn (string $product): array => ['productId' => $product, 'variant' => 'A4', 'quantity' => 10, 'totalPrice' => 1_000], $products);
        $order = $this->post($client, '/api/supplier-orders', ['supplierId' => $supplier, 'orderedOn' => '2026-09-01', 'lines' => $lines]);
        $client->jsonRequest('GET', "/api/supplier-orders/$order");
        $received = array_map(static fn (mixed $line): array => ['lineId' => Json::string($line, 'id'), 'received' => 10], Json::array(Json::decode((string) $client->getResponse()->getContent()), 'lines'));

        $client->enableProfiler();
        $client->jsonRequest('POST', "/api/supplier-orders/$order/reception", ['lines' => $received]);
        self::assertResponseStatusCodeSame(204);
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);

        $reads = 0;
        foreach ($collector->getQueries() as $queries) {
            foreach (\is_array($queries) ? $queries : [] as $query) {
                $sql = \is_array($query) ? ($query['sql'] ?? null) : null;
                $reads += \is_string($sql) && 1 === preg_match('/^\s*SELECT .* FROM (product|stock_item|"order") /is', $sql) ? 1 : 0;
            }
        }

        return $reads;
    }

    private function planCollections(KernelBrowser $client, int $collections, int $designs): void
    {
        for ($i = 0; $i < $collections; ++$i) {
            $collection = $this->post($client, '/api/design-collections', ['name' => uniqid('Collection ')]);
            for ($j = 0; $j < $designs; ++$j) {
                $this->post($client, '/api/designs', ['name' => uniqid('Design '), 'collectionId' => $collection]);
            }
            $this->post($client, "/api/design-collections/$collection/release", ['day' => '2099-03-01', 'eventId' => null, 'steps' => [['label' => 'Impression', 'days' => 2]]]);
        }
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

    private function sellNewProducts(KernelBrowser $client, string $category, int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $client->jsonRequest('POST', '/api/products', ['name' => uniqid('Print '), 'sellingPrice' => 1_500, 'categoryId' => $category]);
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

    private function managedEntitiesOf(KernelBrowser $client, string $url): int
    {
        $client->enableProfiler();
        $client->jsonRequest('GET', $url);
        self::assertResponseIsSuccessful();
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);

        return $collector->getManagedEntityCount();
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
