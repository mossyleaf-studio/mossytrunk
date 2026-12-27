<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Web;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PagePreloadTest extends WebTestCase
{
    use SignsInClient;

    public function testAPageCarriesTheApiResponsesItLoadsOnMount(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Zine </script>', 'sellingPrice' => 1_000, 'categoryId' => CategoriesApi::create($client)]);

        $preloaded = $this->preloadedOn($client, '/products');

        self::assertSame(['/api/products', '/api/categories', '/api/services', '/api/sales-channels'], array_keys($preloaded));
        self::assertSame('Zine </script>', Json::string($preloaded, '/api/products', 0, 'name'));
    }

    public function testTheOrdersPagePreloadsTheEventItIsFilteredOn(): void
    {
        $client = self::signedInClient();
        $event = Json::string(Json::decode($this->post($client, '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12'])), 'id');

        self::assertArrayHasKey("/api/orders?eventId=$event", $this->preloadedOn($client, "/orders?event=$event"));
        self::assertArrayHasKey('/api/orders', $this->preloadedOn($client, '/orders?event=not-an-event'));
    }

    public function testTheSettingsPagePreloadsTheItemsOfEachConnectedService(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/services', ['service' => 'sumup', 'fields' => ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']]);

        $preloaded = $this->preloadedOn($client, '/settings');

        self::assertArrayHasKey('/api/services', $preloaded);
        self::assertArrayHasKey('/api/mossydew', $preloaded);
        self::assertArrayHasKey('/api/services/sumup/items', $preloaded);
    }

    public function testTheEventPagesPreloadThePlanningSettingsOfTheEventFormAndTheEventPreparation(): void
    {
        $client = self::signedInClient();
        $event = Json::string(Json::decode($this->post($client, '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2099-07-09', 'endDate' => '2099-07-12'])), 'id');

        self::assertArrayHasKey('/api/planning-settings', $this->preloadedOn($client, '/events'));
        $preloaded = $this->preloadedOn($client, "/events/$event");
        self::assertArrayHasKey('/api/planning-settings', $preloaded);
        self::assertSame('2099-07-06', Json::string($preloaded, "/api/events/$event/preparation", 'readyBy'));
        self::assertSame(3, Json::int($this->preloadedOn($client, '/settings'), '/api/planning-settings', 'readyDaysBefore'));
    }

    public function testTheCustomersPagePreloadsTheCustomersOnly(): void
    {
        self::assertSame(['/api/customers'], array_keys($this->preloadedOn(self::signedInClient(), '/customers')));
    }

    public function testTheDesignPagesPreloadWhatTheyReadOnMount(): void
    {
        $client = self::signedInClient();
        $design = Json::string(Json::decode($this->post($client, '/api/designs', ['name' => 'Renard'])), 'id');

        self::assertSame(['/api/designs', '/api/categories', '/api/planning'], array_keys($this->preloadedOn($client, '/designs')));
        self::assertSame(["/api/designs/$design", '/api/designs', '/api/categories', "/api/designs/$design/release"], array_keys($this->preloadedOn($client, "/designs/$design")));
    }

    public function testTheCommissionPagePreloadsTheCommissionItsWorkAndTheCustomers(): void
    {
        $client = self::signedInClient();
        $customer = Json::string(Json::decode($this->post($client, '/api/customers', ['kind' => 'private', 'name' => 'Camille'])), 'id');
        $id = Json::string(Json::decode($this->post($client, '/api/commissions', ['customerId' => $customer, 'title' => 'Portrait', 'date' => '2026-01-05', 'lines' => [['name' => 'Portrait', 'quantity' => 1, 'unitPrice' => 100]]])), 'id');

        self::assertSame(["/api/commissions/$id", "/api/commissions/$id/work", '/api/customers'], array_keys($this->preloadedOn($client, "/commissions/$id")));
        self::assertStringContainsString('commissionId', (string) $client->getResponse()->getContent());
    }

    public function testAPastEventPageDoesNotPreloadItsPreparation(): void
    {
        $client = self::signedInClient();
        $event = Json::string(Json::decode($this->post($client, '/api/events', ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2000-07-09', 'endDate' => '2000-07-12'])), 'id');

        $preloaded = $this->preloadedOn($client, "/events/$event");

        self::assertArrayHasKey("/api/events/$event", $preloaded);
        self::assertArrayNotHasKey("/api/events/$event/preparation", $preloaded);
    }

    public function testTheProductReportPagePreloadsTheBestSellersAndTheAnalysisOnly(): void
    {
        $client = self::signedInClient();
        $product = Json::string(Json::decode($this->post($client, '/api/products', ['name' => 'Forêt', 'sellingPrice' => 1_500, 'categoryId' => CategoriesApi::create($client)])), 'id');

        $preloaded = $this->preloadedOn($client, "/reports/products?period=2026&product=$product");

        self::assertSame(['/api/reports/products?period=2026', '/api/reports/products/analysis?period=2026'], array_keys($preloaded));
        self::assertSame('2026', Json::string($preloaded, '/api/reports/products/analysis?period=2026', 'period', 'choice'));
    }

    public function testOnlyTheProductsPagePreloadsTheFullProductList(): void
    {
        $client = self::signedInClient();
        $id = '01M3SZ3G7ZEJ76R9Z0S55P53TQ';

        foreach (['/settings', '/orders', "/orders/$id", '/supplier-orders', "/supplier-orders/$id", '/discounts', "/channels/$id"] as $page) {
            $preloaded = $this->preloadedOn($client, $page);
            self::assertArrayHasKey('/api/products/choices', $preloaded, $page);
            self::assertArrayNotHasKey('/api/products', $preloaded, $page);
        }
        self::assertArrayHasKey('/api/products', $this->preloadedOn($client, '/products'));
    }

    public function testAMissingResourceIsLeftForThePageToFetch(): void
    {
        $client = self::signedInClient();

        self::assertSame(['/api/products/choices', '/api/sales-channels', '/api/discount-rules'], array_keys($this->preloadedOn($client, '/orders/01M3SZ3G7ZEJ76R9Z0S55P53TQ')));
        self::assertSame(['/api/categories', '/api/events/01M3SZ3G7ZEJ76R9Z0S55P53TQ/stock-checks', '/api/planning-settings'], array_keys($this->preloadedOn($client, '/events/01M3SZ3G7ZEJ76R9Z0S55P53TQ')));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(KernelBrowser $client, string $url, array $payload): string
    {
        $client->jsonRequest('POST', $url, $payload);

        return (string) $client->getResponse()->getContent();
    }

    /**
     * @return array<mixed>
     */
    private function preloadedOn(KernelBrowser $client, string $url): array
    {
        $crawler = $client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return Json::decode($crawler->filter('#app-preload')->text());
    }
}
