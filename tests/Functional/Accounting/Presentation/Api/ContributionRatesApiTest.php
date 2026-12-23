<?php

declare(strict_types=1);

namespace App\Tests\Functional\Accounting\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ContributionRatesApiTest extends WebTestCase
{
    use SignsInClient;

    private const string URL = '/api/accounting/contribution-rates';

    public function testTheRatesOfAYearReachEveryEstimateOfThatYearOnly(): void
    {
        $client = self::signedInClient();
        $year = (int) new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'))->format('Y');
        self::assertSame([['year' => $year, 'sales' => 1_280, 'commissions' => 1_217]], self::years($client));

        $product = self::post($client, '/api/products', ['name' => 'Print', 'sellingPrice' => 10_000, 'categoryId' => CategoriesApi::create($client)]);
        self::post($client, '/api/events', ['name' => 'Marché', 'location' => 'Lille', 'startDate' => '2024-05-02', 'endDate' => '2024-05-02']);
        $event = self::post($client, '/api/events', ['name' => 'Salon', 'location' => 'Lille', 'startDate' => '2025-03-01', 'endDate' => '2025-03-01']);
        foreach (['2024-05-02T10:00', '2025-03-01T10:00'] as $placedAt) {
            self::post($client, '/api/orders', ['placedAt' => $placedAt, 'lines' => [['productId' => $product, 'quantity' => 1]]]);
        }
        $commission = self::post($client, '/api/commissions', ['customerId' => self::post($client, '/api/customers', ['kind' => 'private', 'name' => 'Camille Roux']), 'title' => 'Portrait', 'date' => '2025-03-02', 'lines' => [['name' => 'Portrait', 'quantity' => 1, 'unitPrice' => 10_000]]]);
        $client->jsonRequest('POST', "/api/commissions/$commission/payment", ['paidOn' => '2025-04-01']);
        self::assertSame(range($year, 2024), array_column(self::years($client), 'year'));

        $client->jsonRequest('PUT', self::URL, ['years' => [['year' => 2025, 'sales' => 1_230, 'commissions' => 1_000], ['year' => 2024, 'sales' => 2_000, 'commissions' => 1_217]]]);
        self::assertResponseStatusCodeSame(204);

        self::assertSame([['year' => 2025, 'sales' => 1_230, 'commissions' => 1_000], ['year' => 2024, 'sales' => 2_000, 'commissions' => 1_217]], \array_slice(self::years($client), -2));
        $dashboard = self::get($client, '/api/dashboard?year=2025');
        self::assertSame([1_230, 1_000], [Json::at($dashboard, 'total', 'urssaf'), Json::at($dashboard, 'total', 'commissionContributions')]);
        self::assertSame(['sales' => 1_230, 'commissions' => 1_000], Json::array($dashboard, 'rates'));
        self::assertSame(2_000, Json::at(self::get($client, '/api/dashboard?year=2024'), 'total', 'urssaf'));
        $artist = array_column(Json::array(self::get($client, '/api/accounting/artist-author'), 'years'), null, 'year')[2025];
        self::assertSame([10, 1_000], [Json::at($artist, 'rate'), Json::at($artist, 'contribution')]);
        $urssaf = self::get($client, '/api/accounting/urssaf?year=2024');
        self::assertSame([20, 2_000], [Json::at($urssaf, 'periods', 0, 'rate'), Json::at($urssaf, 'yearContribution')]);
        $report = self::get($client, "/api/events/$event/report");
        self::assertSame([12.3, 1_230], [Json::at($report, 'urssaf', 'rate'), Json::at($report, 'urssaf', 'amount')]);
        self::assertSame(12.3, Json::at(self::get($client, "/api/events/$event/target"), 'urssafRate'));
    }

    public function testAYearWithOnlyACommissionOrSavedRatesIsListed(): void
    {
        $client = self::signedInClient();
        $year = (int) new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'))->format('Y');
        $commission = self::post($client, '/api/commissions', ['customerId' => self::post($client, '/api/customers', ['kind' => 'private', 'name' => 'Camille Roux']), 'title' => 'Portrait', 'date' => '2023-03-02', 'lines' => [['name' => 'Portrait', 'quantity' => 1, 'unitPrice' => 10_000]]]);
        $client->jsonRequest('POST', "/api/commissions/$commission/payment", ['paidOn' => '2023-04-01']);
        self::assertSame(range($year, 2023), array_column(self::years($client), 'year'));

        $client->jsonRequest('PUT', self::URL, ['years' => [['year' => 2021, 'sales' => 1_230, 'commissions' => 0]]]);
        self::assertSame(range($year, 2021), array_column(self::years($client), 'year'));
    }

    public function testAnOrderFarFromTodayDoesNotStretchTheListOfYears(): void
    {
        $client = self::signedInClient();
        $year = (int) new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'))->format('Y');
        $product = self::post($client, '/api/products', ['name' => 'Print', 'sellingPrice' => 10_000, 'categoryId' => CategoriesApi::create($client)]);
        foreach (['3024-05-02' => [$year], '1024-05-02' => range($year, 2000)] as $day => $years) {
            self::post($client, '/api/events', ['name' => 'Marché', 'location' => 'Lille', 'startDate' => $day, 'endDate' => $day]);
            self::post($client, '/api/orders', ['placedAt' => $day.'T10:00', 'lines' => [['productId' => $product, 'quantity' => 1]]]);

            self::assertSame($years, array_column(self::years($client), 'year'));
        }
    }

    public function testARateIsRequiredAndAtMostAHundredPercent(): void
    {
        $client = self::signedInClient();

        foreach ([['year' => 2025, 'sales' => 10_001, 'commissions' => 0], ['year' => 2025, 'sales' => 1_230], ['year' => 99, 'sales' => 1_230, 'commissions' => 0]] as $year) {
            $client->jsonRequest('PUT', self::URL, ['years' => [$year]]);
            self::assertResponseStatusCodeSame(422);
        }

        $client->jsonRequest('PUT', self::URL, ['years' => []]);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return array<mixed>
     */
    private static function years(KernelBrowser $client): array
    {
        return Json::array(self::get($client, self::URL), 'years');
    }

    /**
     * @return array<mixed>
     */
    private static function get(KernelBrowser $client, string $url): array
    {
        $client->jsonRequest('GET', $url);
        self::assertResponseIsSuccessful();

        return Json::decode((string) $client->getResponse()->getContent());
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function post(KernelBrowser $client, string $url, array $body): string
    {
        $client->jsonRequest('POST', $url, $body);
        self::assertResponseIsSuccessful((string) $client->getResponse()->getContent());

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }
}
