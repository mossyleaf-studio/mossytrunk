<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commission\Presentation\Api;

use App\Shared\Domain\BusinessTime;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CommissionApiTest extends WebTestCase
{
    use SignsInClient;

    public function testCreateEditListAndDelete(): void
    {
        $client = self::signedInClient();
        $customer = self::customer($client);

        $client->jsonRequest('POST', '/api/commissions', ['customerId' => $customer, 'title' => 'Portrait de famille', 'date' => '2026-03-02', 'note' => 'Format A3', 'lines' => [
            ['name' => 'Portrait', 'quantity' => 2, 'unitPrice' => 4_500],
            ['name' => 'Croquis offert', 'quantity' => 1, 'unitPrice' => 0],
        ]]);
        self::assertResponseStatusCodeSame(201);
        $created = self::body($client);
        $id = Json::string($created, 'id');
        self::assertSame(9_000, Json::at($created, 'total'));

        $client->jsonRequest('PUT', "/api/commissions/$id", ['customerId' => $customer, 'title' => 'Fresque', 'date' => '2026-03-03', 'lines' => [
            ['name' => 'Fresque', 'details' => " Fond forêt\nVernis mat ", 'quantity' => 1, 'unitPrice' => 20_000],
            ['name' => 'Cadre', 'details' => ' ', 'quantity' => 3, 'unitPrice' => 1_000],
        ]]);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('GET', "/api/commissions/$id");
        $commission = self::body($client);
        self::assertSame(['Fresque', 'Cadre'], array_column(Json::array($commission, 'lines'), 'name'));
        self::assertSame(["Fond forêt\nVernis mat", null], array_column(Json::array($commission, 'lines'), 'details'));
        self::assertSame(23_000, Json::at($commission, 'total'));
        self::assertNull(Json::at($commission, 'note'));

        $client->jsonRequest('GET', '/api/commissions');
        self::assertSame([['id' => $id, 'date' => '2026-03-03', 'customerName' => 'Camille Roux', 'title' => 'Fresque', 'total' => 23_000, 'paidOn' => null]], self::body($client));

        $client->jsonRequest('DELETE', "/api/commissions/$id");
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/commissions');
        self::assertSame([], self::body($client));
    }

    public function testMarkAsPaidAndUndo(): void
    {
        $client = self::signedInClient();
        $id = self::commission($client, self::customer($client));
        $today = BusinessTime::day(new \DateTimeImmutable());

        foreach ([$today, '2025-12-31'] as $day) {
            $client->jsonRequest('POST', "/api/commissions/$id/payment", ['paidOn' => $day]);
            self::assertResponseIsSuccessful();
            $client->jsonRequest('GET', '/api/commissions');
            self::assertSame($day, Json::at(self::body($client), 0, 'paidOn'));

            $client->jsonRequest('DELETE', "/api/commissions/$id/payment");
            self::assertResponseIsSuccessful();
            self::assertNull(Json::at(self::body($client), 'paidOn'));
        }
    }

    public function testWhatAPaymentOrACommissionForbidsIsRefused(): void
    {
        $client = self::signedInClient();
        $customer = self::customer($client);
        $id = self::commission($client, $customer);

        $client->jsonRequest('POST', "/api/commissions/$id/payment", ['paidOn' => BusinessTime::day(new \DateTimeImmutable('+2 days'))]);
        self::assertRefused($client, 'The payment day cannot be in the future.');

        $client->jsonRequest('POST', "/api/commissions/$id/payment", ['paidOn' => '2026-03-02']);
        $client->jsonRequest('DELETE', "/api/commissions/$id");
        self::assertRefused($client, 'This commission is paid: undo its payment first.');

        $client->jsonRequest('DELETE', "/api/customers/$customer");
        self::assertRefused($client, 'This customer has commissions and cannot be deleted.');
    }

    public function testAWrongLineIsRefusedOnItsField(): void
    {
        $client = self::signedInClient();
        $customer = self::customer($client);

        $client->jsonRequest('POST', '/api/commissions', ['customerId' => $customer, 'title' => 'Portrait', 'date' => '2026-03-02', 'lines' => [['name' => ' ', 'quantity' => 0, 'unitPrice' => -1]]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['lines[0].name', 'lines[0].quantity', 'lines[0].unitPrice'], array_column(Json::array(self::body($client), 'violations'), 'propertyPath'));
    }

    #[TestWith([2_000, 201])]
    #[TestWith([2_001, 422])]
    public function testTheDetailsOfALineHoldAtMost2000Characters(int $length, int $status): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/commissions', ['customerId' => self::customer($client), 'title' => 'Portrait', 'date' => '2026-03-02', 'lines' => [['name' => 'Portrait', 'details' => str_repeat('é', $length), 'quantity' => 1, 'unitPrice' => 100]]]);

        self::assertResponseStatusCodeSame($status);
    }

    #[IgnoreDeprecations]
    public function testAQuantityIsAWholeNumber(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/commissions', ['customerId' => self::customer($client), 'title' => 'Portrait', 'date' => '2026-03-02', 'lines' => [['name' => 'Portrait', 'quantity' => 1.5, 'unitPrice' => 100]]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('lines[0].quantity', Json::string(self::body($client), 'violations', 0, 'propertyPath'));
    }

    public function testAnUnknownCommissionOrCustomerIsNotFound(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('GET', '/api/commissions/01ARZ3NDEKTSV4RRFFQ69G5FAV');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('Commission not found (01ARZ3NDEKTSV4RRFFQ69G5FAV).', Json::string(self::body($client), 'detail'));

        $client->jsonRequest('POST', '/api/commissions', ['customerId' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'title' => 'Portrait', 'date' => '2026-03-02', 'lines' => [['name' => 'Portrait', 'quantity' => 1, 'unitPrice' => 100]]]);
        self::assertResponseStatusCodeSame(404);
    }

    private static function customer(KernelBrowser $client): string
    {
        $client->jsonRequest('POST', '/api/customers', ['kind' => 'private', 'name' => 'Camille Roux']);

        return Json::string(self::body($client), 'id');
    }

    private static function commission(KernelBrowser $client, string $customerId): string
    {
        $client->jsonRequest('POST', '/api/commissions', ['customerId' => $customerId, 'title' => 'Portrait', 'date' => '2026-03-02', 'lines' => [['name' => 'Portrait', 'quantity' => 1, 'unitPrice' => 4_500]]]);

        return Json::string(self::body($client), 'id');
    }

    /**
     * @return array<mixed>
     */
    private static function body(KernelBrowser $client): array
    {
        return Json::decode((string) $client->getResponse()->getContent());
    }

    private static function assertRefused(KernelBrowser $client, string $detail): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame($detail, Json::string(self::body($client), 'detail'));
    }
}
