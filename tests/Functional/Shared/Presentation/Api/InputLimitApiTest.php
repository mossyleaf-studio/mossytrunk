<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class InputLimitApiTest extends WebTestCase
{
    use SignsInClient;

    private const string ID = '01J00000000000000000000000';
    private const int AMOUNT = 2_147_483_647;
    private const int QUANTITY = 1_000_000;
    private const int DAYS = 365;

    /**
     * @return iterable<string, array{string, string, array<mixed>, string, int|float, int|float}>
     */
    public static function fields(): iterable
    {
        $id = self::ID;
        $amount = [self::AMOUNT, self::AMOUNT + 1];
        $quantity = [self::QUANTITY, self::QUANTITY + 1];
        $days = [self::DAYS, self::DAYS + 1];
        $put = static fn (string $url, array $body, string $path, int|float $limit, int|float $above): array => ['PUT', $url, $body, $path, $limit, $above];
        $post = static fn (string $url, array $body, string $path, int|float $limit, int|float $above): array => ['POST', $url, $body, $path, $limit, $above];
        $value = '%value%';

        yield 'product selling price' => $post('/api/products', ['sellingPrice' => $value], 'sellingPrice', ...$amount);
        yield 'product format price' => $post('/api/products', ['formatPrices' => ['A4' => $value]], 'formatPrices[A4]', ...$amount);
        yield 'product channel price' => $post('/api/products', ['channelPrices' => [['channelId' => $id, 'price' => $value]]], 'channelPrices[0].price', ...$amount);
        yield 'product low stock threshold' => $post('/api/products', ['lowStockThreshold' => $value], 'lowStockThreshold', ...$quantity);
        yield 'batch selling price' => $post('/api/products/batch', ['sellingPrice' => $value], 'sellingPrice', ...$amount);
        yield 'batch channel price' => $post('/api/products/batch', ['channelPrice' => ['mode' => 'fixed', 'price' => $value]], 'channelPrice.price', ...$amount);
        yield 'batch low stock threshold' => $post('/api/products/batch', ['lowStockThreshold' => $value], 'lowStockThreshold', ...$quantity);
        yield 'batch adjustment percent' => $post('/api/products/batch', ['channelPrice' => ['mode' => 'derived', 'adjustment' => $value, 'adjustmentUnit' => 'percent']], 'channelPrice.adjustment', 10_000, 10_000.01);
        yield 'batch adjustment percent below' => $post('/api/products/batch', ['channelPrice' => ['mode' => 'derived', 'adjustment' => $value, 'adjustmentUnit' => 'percent']], 'channelPrice.adjustment', -10_000, -10_000.01);
        yield 'batch adjustment amount' => $post('/api/products/batch', ['channelPrice' => ['mode' => 'derived', 'adjustment' => $value, 'adjustmentUnit' => 'amount']], 'channelPrice.adjustment', ...$amount);
        yield 'batch adjustment amount below' => $post('/api/products/batch', ['channelPrice' => ['mode' => 'derived', 'adjustment' => $value, 'adjustmentUnit' => 'amount']], 'channelPrice.adjustment', -self::AMOUNT, -self::AMOUNT - 1);
        yield 'category usual price' => $post('/api/categories', ['usualPrices' => ['A4' => $value]], 'usualPrices[A4]', ...$amount);
        yield 'category update usual price' => $put("/api/categories/$id", ['usualPrices' => ['A4' => $value]], 'usualPrices[A4]', ...$amount);
        yield 'single channel price' => $put("/api/products/$id/channel-prices/$id", ['price' => $value], 'price', ...$amount);
        yield 'price history' => $post("/api/products/$id/prices", ['price' => $value], 'price', ...$amount);
        yield 'amended price history' => $put("/api/products/$id/prices/$id", ['price' => $value], 'price', ...$amount);
        yield 'rendition format price' => $put("/api/designs/$id/renditions/$id", ['formatPrices' => ['A4' => $value]], 'formatPrices[A4]', ...$amount);
        yield 'commission unit price' => $post('/api/commissions', ['lines' => [['unitPrice' => $value]]], 'lines[0].unitPrice', ...$amount);
        yield 'commission quantity' => $post('/api/commissions', ['lines' => [['quantity' => $value]]], 'lines[0].quantity', ...$quantity);
        yield 'discount value' => $post('/api/discount-rules', ['action' => ['value' => $value]], 'action.value', ...$amount);
        yield 'discount condition quantity' => $post('/api/discount-rules', ['conditions' => [['quantity' => $value]]], 'conditions[0].quantity', ...$quantity);
        yield 'donation' => $post("/api/events/$id/donations", ['amount' => $value], 'amount', ...$amount);
        yield 'expense amount' => $post("/api/events/$id/expenses", ['amount' => $value], 'amount', ...$amount);
        yield 'expense events' => $post("/api/events/$id/expenses", ['sharedOverEvents' => $value], 'sharedOverEvents', ...$days);
        yield 'event ready days' => $post('/api/events', ['readyDaysBefore' => $value], 'readyDaysBefore', ...$days);
        yield 'settings ready days' => $put('/api/planning-settings', ['readyDaysBefore' => $value], 'readyDaysBefore', ...$days);
        yield 'supplier lead days' => $post('/api/suppliers', ['leadDays' => $value], 'leadDays', ...$days);
        yield 'planned restock lead days' => $post('/api/restocks', ['leadDays' => $value], 'leadDays', ...$days);
        yield 'postage' => $put("/api/orders/$id/postage", ['postage' => $value], 'postage', ...$amount);
        yield 'supplier line price' => $post('/api/supplier-orders', ['lines' => [['totalPrice' => $value]]], 'lines[0].totalPrice', ...$amount);
        yield 'supplier line quantity' => $post('/api/supplier-orders', ['lines' => [['quantity' => $value]]], 'lines[0].quantity', ...$quantity);
        yield 'supplier line received' => $post('/api/supplier-orders', ['lines' => [['received' => $value]]], 'lines[0].received', ...$quantity);
        yield 'supplier discount' => $post('/api/supplier-orders', ['discount' => $value], 'discount', ...$amount);
        yield 'supplier delivery fees' => $post('/api/supplier-orders', ['deliveryFees' => $value], 'deliveryFees', ...$amount);
        yield 'supplier exchange rate' => $post('/api/supplier-orders', ['exchangeRate' => $value], 'exchangeRate', 1_000, 1_000.01);
        yield 'reception' => $post("/api/supplier-orders/$id/reception", ['lines' => [['lineId' => $id, 'received' => $value]]], 'lines[0].received', ...$quantity);
        yield 'channel cost' => $post("/api/sales-channels/$id/costs", ['amount' => $value], 'amount', ...$amount);
        yield 'restock quantity' => $post('/api/stock/restock', ['quantity' => $value], 'quantity', ...$quantity);
        yield 'restock paid' => $post('/api/stock/restock', ['totalPaid' => $value], 'totalPaid', ...$amount);
        yield 'stock count' => $post("/api/events/$id/stock-checks", ['items' => [['counted' => $value]]], 'items[0].counted', ...$quantity);
    }

    /**
     * @param array<mixed> $body
     */
    #[DataProvider('fields')]
    public function testAValueAboveWhatItsFieldHoldsIsRefusedOnThatField(string $method, string $url, array $body, string $path, int|float $limit, int|float $above): void
    {
        $client = self::signedInClient();

        $client->jsonRequest($method, $url, self::filled($body, $limit));
        self::assertLessThan(500, $client->getResponse()->getStatusCode());
        self::assertNotContains($path, self::refused((string) $client->getResponse()->getContent()));

        $client->jsonRequest($method, $url, self::filled($body, $above));
        self::assertResponseStatusCodeSame(422);
        self::assertContains($path, self::refused((string) $client->getResponse()->getContent()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languages(): iterable
    {
        yield 'French' => ['fr', 'Le montant ne peut pas dépasser 21 474 836,47.'];
        yield 'English' => ['en', 'The amount cannot exceed 21,474,836.47.'];
    }

    #[DataProvider('languages')]
    public function testTheRefusalIsTranslated(string $language, string $message): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/stock/restock', ['totalPaid' => self::AMOUNT + 1], ['HTTP_ACCEPT_LANGUAGE' => $language]);

        $violations = Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations');
        self::assertContains($message, array_column($violations, 'title'));
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<mixed>
     */
    private static function filled(array $body, int|float $value): array
    {
        return array_map(static fn (mixed $entry): mixed => match (true) {
            '%value%' === $entry => $value,
            \is_array($entry) => self::filled($entry, $value),
            default => $entry,
        }, $body);
    }

    /**
     * @return array<mixed>
     */
    private static function refused(string $content): array
    {
        $problem = json_decode($content, true);

        return \is_array($problem) && \is_array($problem['violations'] ?? null) ? array_column($problem['violations'], 'propertyPath') : [];
    }
}
