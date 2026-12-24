<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

final class ListLimitApiTest extends WebTestCase
{
    use SignsInClient;

    private const array LINE = ['productId' => 'nope', 'quantity' => 1];

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('overlongLists')]
    public function testAnOverlongListIsRefusedWithOneViolation(string $method, string $url, array $body, string $field, int $max): void
    {
        $client = self::signedInClient();

        $client->jsonRequest($method, str_replace('{ulid}', (string) new Ulid(), $url), $body, ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        self::assertResponseStatusCodeSame(422, (string) $client->getResponse()->getContent());
        $found = [];
        foreach (Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations') as $violation) {
            self::assertIsArray($violation);
            $path = Json::string($violation, 'propertyPath');
            if (str_starts_with($path, $field)) {
                $found[] = [$path, Json::string($violation, 'title')];
            }
        }
        self::assertSame([[$field, \sprintf('This list cannot hold more than %d entries.', $max)]], $found);
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string, int}>
     */
    public static function overlongLists(): iterable
    {
        $many = static fn (mixed $item, int $max): array => array_fill(0, $max + 1, $item);
        $keys = static fn (mixed $item, int $max): array => array_combine(array_map(static fn (int $i): string => "k$i", range(0, $max)), $many($item, $max));

        foreach (['preview' => '/api/orders/preview', 'order' => '/api/orders'] as $name => $url) {
            yield "$name lines" => ['POST', $url, ['lines' => $many(self::LINE, 500)], 'lines', 500];
            yield "$name discounts" => ['POST', $url, ['discountRuleIds' => $many('nope', 500)], 'discountRuleIds', 500];
        }
        yield 'split lines' => ['POST', '/api/orders/{ulid}/lines/{ulid}/split', ['lines' => $many(self::LINE, 500)], 'lines', 500];
        yield 'split along' => ['POST', '/api/orders/{ulid}/lines/{ulid}/split', ['alongWith' => $many('nope', 500)], 'alongWith', 500];
        yield 'order deletion' => ['POST', '/api/orders/deletion', ['orderIds' => $many('nope', 10_000)], 'orderIds', 10_000];
        yield 'supplied orders' => ['POST', '/api/orders/supplies', ['orderIds' => $many('nope', 10_000)], 'orderIds', 10_000];
        yield 'order supplies' => ['POST', '/api/orders/supplies', ['supplies' => $many(['supplyId' => 'nope'], 500)], 'supplies', 500];
        yield 'deleted products' => ['POST', '/api/products/deletion', ['productIds' => $many('nope', 10_000)], 'productIds', 10_000];
        yield 'batch products' => ['POST', '/api/products/batch', ['productIds' => $many('nope', 10_000)], 'productIds', 10_000];
        yield 'batch variants' => ['POST', '/api/products/batch', ['addVariants' => $many('', 500)], 'addVariants', 500];
        yield 'stock check' => ['POST', '/api/events/{ulid}/stock-checks', ['items' => $many(['productId' => 'nope'], 10_000)], 'items', 10_000];
        yield 'supplier order lines' => ['POST', '/api/supplier-orders', ['lines' => $many(['productId' => 'nope'], 1_000), 'receivedOn' => '2026-07-01'], 'lines', 1_000];
        yield 'reception lines' => ['POST', '/api/supplier-orders/{ulid}/reception', ['lines' => $many(['lineId' => 'nope'], 1_000)], 'lines', 1_000];
        yield 'design variants' => ['POST', '/api/designs', ['variants' => $many('', 500)], 'variants', 500];
        yield 'design categories' => ['POST', '/api/designs', ['categoryIds' => $many('nope', 500)], 'categoryIds', 500];
        yield 'product variants' => ['POST', '/api/products', ['variants' => $many('', 500)], 'variants', 500];
        yield 'product channel prices' => ['POST', '/api/products', ['channelPrices' => $many(['channelId' => 'nope'], 500)], 'channelPrices', 500];
        yield 'product format prices' => ['POST', '/api/products', ['formatPrices' => $keys(null, 500)], 'formatPrices', 500];
        yield 'category variants' => ['POST', '/api/categories', ['variants' => $many('', 500)], 'variants', 500];
        yield 'category prices' => ['POST', '/api/categories', ['usualPrices' => $keys(-1, 500)], 'usualPrices', 500];
        yield 'archived variants' => ['PUT', '/api/categories/{ulid}', ['archivedVariants' => $many('', 500)], 'archivedVariants', 500];
        yield 'commission lines' => ['POST', '/api/commissions', ['lines' => $many(['label' => ''], 500)], 'lines', 500];
        yield 'discount conditions' => ['POST', '/api/discount-rules', ['conditions' => $many(['quantity' => 0], 500)], 'conditions', 500];
        yield 'discount targets' => ['POST', '/api/discount-rules', ['conditions' => [['targets' => $many(['kind' => 'nope'], 500)]]], 'conditions[0].targets', 500];
        yield 'connection fields' => ['POST', '/api/services', ['fields' => $keys('x', 500)], 'fields', 500];
        yield 'contribution years' => ['PUT', '/api/accounting/contribution-rates', ['years' => $many(['year' => 1], 500)], 'years', 500];
        yield 'planning steps' => ['PUT', '/api/planning-settings', ['steps' => $many(['name' => ''], 500)], 'steps', 500];
        yield 'late releases' => ['POST', '/api/late-releases', ['releases' => $many(['id' => ''], 500)], 'releases', 500];
        yield 'previewed late releases' => ['POST', '/api/late-releases/preview', ['releases' => $many(['id' => ''], 500)], 'releases', 500];
        yield 'charged orders' => ['POST', '/api/orders/charges', ['orderIds' => $many('nope', 10_000)], 'orderIds', 10_000];
        yield 'channel supplies' => ['PUT', '/api/sales-channels/{ulid}/supplies', ['supplyIds' => $many('nope', 500)], 'supplyIds', 500];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('overlargeProducts')]
    public function testTooManyWritesAtOnceAreRefused(string $url, array $body, string $path): void
    {
        $client = self::signedInClient();

        self::assertContains($path, $this->paths($client, 'POST', $url, $body));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function overlargeProducts(): iterable
    {
        $ids = array_map(static fn (): string => (string) new Ulid(), range(1, 101));
        $names = array_map(static fn (int $i): string => "v$i", range(1, 100));

        yield 'supplies on orders' => ['/api/orders/supplies', ['orderIds' => $ids, 'supplies' => array_fill(0, 100, ['supplyId' => 'nope'])], 'supplies'];
        yield 'added variants on products' => ['/api/products/batch', ['productIds' => $ids, 'addVariants' => $names], 'addVariants'];
        yield 'removed variants on products' => ['/api/products/batch', ['productIds' => $ids, 'removeVariants' => $names], 'removeVariants'];
    }

    public function testFiveHundredLinesAreAccepted(): void
    {
        $client = self::signedInClient();
        $print = $this->product($client);

        $client->jsonRequest('POST', '/api/orders/preview', ['placedAt' => '2026-07-10T15:30', 'lines' => array_fill(0, 500, ['productId' => $print, 'quantity' => 1])]);

        self::assertResponseStatusCodeSame(200, (string) $client->getResponse()->getContent());
    }

    public function testASupplierOrderIsNotPlacedAsReceived(): void
    {
        $client = self::signedInClient();
        $print = $this->product($client);
        $client->jsonRequest('POST', '/api/suppliers', ['name' => 'Imprimerie']);
        $supplier = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $line = ['productId' => $print, 'quantity' => 2, 'totalPrice' => 100];

        foreach ([['2026-07-02', $line + ['received' => 2]], ['2026-07-02', $line], [null, $line + ['received' => 0]]] as [$receivedOn, $sent]) {
            $client->jsonRequest('POST', '/api/supplier-orders', ['supplierId' => $supplier, 'orderedOn' => '2026-07-01', 'receivedOn' => $receivedOn, 'lines' => [$sent]], ['HTTP_ACCEPT_LANGUAGE' => 'en']);

            self::assertResponseStatusCodeSame(422);
            self::assertSame('A reception is recorded after the supplier order is created.', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
        }
        $client->jsonRequest('GET', '/api/supplier-orders');
        self::assertSame([], Json::decode((string) $client->getResponse()->getContent()));
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('refusedEntries')]
    public function testEveryEntryOfABoundedListIsStillChecked(string $method, string $url, array $body, string $path): void
    {
        $client = self::signedInClient();

        self::assertContains($path, $this->paths($client, $method, $url, $body));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string}>
     */
    public static function refusedEntries(): iterable
    {
        $tooLong = str_repeat('a', 101);
        foreach (['design' => ['POST', '/api/designs', 'variants'], 'category' => ['POST', '/api/categories', 'variants'], 'revised category' => ['PUT', '/api/categories/{ulid}', 'variants'], 'archived' => ['PUT', '/api/categories/{ulid}', 'archivedVariants']] as $name => [$method, $url, $field]) {
            yield "$name variant that is no text" => [$method, $url, [$field => [5]], $field.'[0]'];
            yield "$name variant too long" => [$method, $url, [$field => [$tooLong]], $field.'[0]'];
            yield "$name variant left blank" => [$method, $url, [$field => ['']], $field.'[0]'];
        }
        yield 'added variant that is no text' => ['POST', '/api/products/batch', ['addVariants' => [5]], 'addVariants[0]'];
        yield 'product variant that is no text' => ['POST', '/api/products', ['variants' => [5]], 'variants[0]'];
        yield 'usual price that is no integer' => ['POST', '/api/categories', ['usualPrices' => ['A4' => '12']], 'usualPrices[A4]'];
        yield 'revised usual price that is no integer' => ['PUT', '/api/categories/{ulid}', ['usualPrices' => ['A4' => '12']], 'usualPrices[A4]'];
        yield 'negative usual price' => ['POST', '/api/categories', ['usualPrices' => ['A4' => -1]], 'usualPrices[A4]'];
        yield 'negative revised usual price' => ['PUT', '/api/categories/{ulid}', ['usualPrices' => ['A4' => -1]], 'usualPrices[A4]'];
        yield 'negative format price' => ['POST', '/api/products', ['formatPrices' => ['A4' => -1]], 'formatPrices[A4]'];
        yield 'format price that is no integer' => ['POST', '/api/products', ['formatPrices' => ['A4' => '12']], 'formatPrices[A4]'];
        yield 'missing format price among 500' => ['POST', '/api/products', ['formatPrices' => array_fill_keys(array_map(static fn (int $i): string => "k$i", range(1, 500)), null)], 'formatPrices[k500]'];
        yield 'missing received quantity among 1000' => ['PUT', '/api/supplier-orders/{ulid}', ['receivedOn' => '2026-07-02', 'lines' => array_fill(0, 1_000, ['productId' => 'nope'])], 'lines[999].received'];
    }

    public function testAHundredCharactersAreAVariant(): void
    {
        $client = self::signedInClient();
        $variant = str_repeat('a', 100);

        foreach ([['POST', '/api/designs', 'variants'], ['POST', '/api/categories', 'variants'], ['PUT', '/api/categories/{ulid}', 'variants'], ['PUT', '/api/categories/{ulid}', 'archivedVariants']] as [$method, $url, $field]) {
            self::assertNotContains($field.'[0]', $this->paths($client, $method, $url, [$field => [$variant]]));
        }
    }

    public function testAnEmptyReceptionDateAsksForNoReceivedQuantity(): void
    {
        $client = self::signedInClient();

        self::assertNotContains('lines[0].received', $this->paths($client, 'PUT', '/api/supplier-orders/{ulid}', ['receivedOn' => '', 'lines' => [['productId' => 'nope']]]));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private function paths(KernelBrowser $client, string $method, string $url, array $body): array
    {
        $client->jsonRequest($method, str_replace('{ulid}', (string) new Ulid(), $url), $body);
        self::assertResponseStatusCodeSame(422, (string) $client->getResponse()->getContent());

        $paths = [];
        foreach (Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations') as $violation) {
            self::assertIsArray($violation);
            $paths[] = Json::string($violation, 'propertyPath');
        }

        return $paths;
    }

    private function product(KernelBrowser $client): string
    {
        $client->jsonRequest('POST', '/api/products', ['name' => 'Print', 'sellingPrice' => 100, 'categoryId' => CategoriesApi::create($client)]);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }
}
