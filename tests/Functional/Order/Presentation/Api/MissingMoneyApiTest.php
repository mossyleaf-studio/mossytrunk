<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

final class MissingMoneyApiTest extends WebTestCase
{
    use SignsInClient;

    private const SELLING_PRICE = 'The selling price is required.';
    private const PRICE_PAID = 'The price paid is required.';

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('missingMoney')]
    public function testAMissingMoneyValueIsRequiredNotNegative(string $method, string $url, array $payload, string $path, string $message): void
    {
        $client = self::signedInClient();

        $client->jsonRequest($method, str_replace('{ulid}', (string) new Ulid(), $url), $payload);

        self::assertResponseStatusCodeSame(422);
        $violations = Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations');
        self::assertContains([$path, $message], array_map(
            static fn (mixed $violation): array => [Json::at($violation, 'propertyPath'), Json::at($violation, 'title')],
            $violations,
        ));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string, string}>
     */
    public static function missingMoney(): iterable
    {
        $ulid = (string) new Ulid();

        yield 'create product' => ['POST', '/api/products', ['name' => 'Sticker', 'categoryId' => $ulid], 'sellingPrice', self::SELLING_PRICE];
        yield 'update product' => ['PUT', '/api/products/{ulid}', ['name' => 'Sticker', 'categoryId' => $ulid], 'sellingPrice', self::SELLING_PRICE];
        yield 'create format' => ['POST', '/api/formats', ['name' => 'Print', 'categoryId' => $ulid], 'sellingPrice', self::SELLING_PRICE];
        yield 'update format' => ['PUT', '/api/formats/{ulid}', ['name' => 'Print', 'categoryId' => $ulid], 'sellingPrice', self::SELLING_PRICE];
        yield 'adjust rendition' => ['PUT', '/api/designs/{ulid}/renditions/{ulid}', ['productName' => 'Print'], 'sellingPrice', self::SELLING_PRICE];
        yield 'restock' => ['POST', '/api/stock/restock', ['productId' => $ulid, 'quantity' => 1], 'totalPaid', self::PRICE_PAID];
        yield 'place supplier order' => ['POST', '/api/supplier-orders', self::supplierOrder(['quantity' => 1]), 'lines[0].totalPrice', self::PRICE_PAID];
        yield 'revise supplier order' => ['PUT', '/api/supplier-orders/{ulid}', self::supplierOrder(['quantity' => 1]), 'lines[0].totalPrice', self::PRICE_PAID];
        yield 'received order line' => ['POST', '/api/supplier-orders', self::supplierOrder(['quantity' => 1, 'totalPrice' => 100], '2026-09-02'), 'lines[0].received', 'The received quantity is required.'];
        yield 'record price' => ['POST', '/api/products/{ulid}/prices', ['since' => '2026-07-01'], 'price', self::SELLING_PRICE];
        yield 'amend price' => ['PUT', '/api/products/{ulid}/prices/{ulid}', ['since' => '2026-07-01'], 'price', self::SELLING_PRICE];
        yield 'channel price' => ['PUT', '/api/products/{ulid}/channel-prices/{ulid}', ['custom' => true], 'price', self::SELLING_PRICE];
        yield 'add channel cost' => ['POST', '/api/sales-channels/{ulid}/costs', ['label' => 'Fee', 'kind' => 'fixed'], 'amount', 'The amount is required.'];
        yield 'revise channel cost' => ['PUT', '/api/sales-channels/{ulid}/costs/{ulid}', ['label' => 'Fee', 'kind' => 'fixed'], 'amount', 'The amount is required.'];
    }

    public function testAChannelPriceFollowingTheMainOneNeedsNoAmount(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('PUT', '/api/products/'.new Ulid().'/channel-prices/'.new Ulid(), ['price' => null]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testASupplyNeedsNoSellingPrice(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/products', ['name' => 'Sleeve', 'categoryId' => CategoriesApi::create($client), 'kind' => 'supply']);

        self::assertResponseStatusCodeSame(201);
    }

    /**
     * @param array<string, mixed> $line
     *
     * @return array<string, mixed>
     */
    private static function supplierOrder(array $line, ?string $receivedOn = null): array
    {
        return [
            'supplierId' => (string) new Ulid(),
            'orderedOn' => '2026-09-01',
            'receivedOn' => $receivedOn,
            'lines' => [['productId' => (string) new Ulid()] + $line],
        ];
    }
}
