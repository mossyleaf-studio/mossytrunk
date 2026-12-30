<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Api;

use App\Tests\Support\CreatesProducts;
use App\Tests\Support\SignsInClient;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ImpossibleDatesTest extends WebTestCase
{
    use CreatesProducts;
    use SignsInClient;

    private const string ULID = '01J00000000000000000000000';

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string}>
     */
    public static function impossibleDates(): iterable
    {
        $order = ['lines' => [['productId' => self::ULID, 'variant' => null, 'quantity' => 1]]];
        $supplierOrder = ['supplierId' => self::ULID, 'lines' => [['productId' => self::ULID, 'quantity' => 1, 'totalPrice' => 100]]];
        $event = ['name' => 'Salon', 'location' => 'Lyon'];

        foreach (['2026-13-01' => 'month 13', '2026-02-31' => '31 February'] as $day => $case) {
            yield "order, $case" => ['POST', '/api/orders', $order + ['placedAt' => $day.'T10:00'], 'placedAt'];
            yield "order with seconds, $case" => ['POST', '/api/orders', $order + ['placedAt' => $day.'T10:00:30'], 'placedAt'];
            yield "event start, $case" => ['POST', '/api/events', $event + ['startDate' => $day, 'endDate' => '2026-12-31'], 'startDate'];
            yield "event end, $case" => ['POST', '/api/events', $event + ['startDate' => '2026-01-01', 'endDate' => $day], 'endDate'];
            yield "expense, $case" => ['POST', '/api/events/'.self::ULID.'/expenses', ['label' => 'Stand', 'amount' => 100, 'sharedOverEvents' => 2, 'sharedUntil' => $day], 'sharedUntil'];
            yield "supplier order, $case" => ['POST', '/api/supplier-orders', $supplierOrder + ['orderedOn' => $day], 'orderedOn'];
            yield "discount rule, $case" => ['POST', '/api/discount-rules', ['name' => 'Rule', 'manual' => true, 'startsOn' => $day], 'startsOn'];
            yield "csv export from, $case" => ['GET', "/api/accounting/orders.csv?from=$day&to=2026-12-31", [], 'from'];
            yield "csv export to, $case" => ['GET', "/api/accounting/orders.csv?from=2026-01-01&to=$day", [], 'to'];
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('impossibleDates')]
    public function testAnImpossibleDateIsRefusedAsInvalid(string $method, string $url, array $body, string $field): void
    {
        $client = self::signedInClient();

        $client->jsonRequest($method, $url, $body);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($field.': ', (string) $client->getResponse()->getContent());
    }

    public function testAnOrderPlacedAtAValidMomentWithOrWithoutSecondsIsAccepted(): void
    {
        $client = self::signedInClient();
        self::openTransaction();
        $badge = self::createProduct('Badge', 300);
        self::getContainer()->get(Connection::class)->commit();

        foreach (['2026-07-10T15:30', '2026-07-10T15:30:12'] as $placedAt) {
            $client->jsonRequest('POST', '/api/orders/preview', ['placedAt' => $placedAt, 'lines' => [['productId' => $badge, 'variant' => null, 'quantity' => 1]]]);
            self::assertResponseStatusCodeSame(200);
        }
    }
}
