<?php

declare(strict_types=1);

namespace App\Tests\Functional\Event\Presentation\Api;

use App\Event\Domain\Event;
use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class EventStatusApiTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use SignsInClient;

    private const array JULY = ['name' => 'Japan Expo', 'location' => 'Villepinte', 'startDate' => '2027-07-01', 'endDate' => '2027-07-31', 'status' => 'to_apply', 'approximate' => true, 'closing' => 'day', 'closesOn' => '2026-12-20'];

    public function testAnApplicationIsKeptWithItsWholeMonthAndItsClosing(): void
    {
        $client = self::signedInClient();
        $id = self::schedule($client, self::JULY);

        $event = self::read($client, "/api/events/$id");
        self::assertSame(['to_apply', true, '2027-07-01', '2027-07-31', null, 'day', '2026-12-20', null], [$event['status'], $event['approximate'], $event['startDate'], $event['endDate'], $event['opensOn'], $event['closing'], $event['closesOn'], $event['applicationLink']]);
        self::assertSame([$id], array_column(self::read($client, '/api/events/unconfirmed'), 'id'));
        self::assertSame([], self::read($client, '/api/events'));
        self::schedule($client, ['startDate' => '2020-07-01', 'endDate' => '2020-07-31', 'closing' => 'not_announced', 'closesOn' => null] + self::JULY);
        self::assertSame(['past', 'upcoming'], array_column(self::read($client, '/api/events/unconfirmed'), 'timing', null));

        foreach (['until_event', 'not_announced'] as $closing) {
            $client->jsonRequest('PUT', "/api/events/$id", ['closing' => $closing, 'applicationLink' => ' https://example.org/apply '] + self::JULY);
            self::assertResponseStatusCodeSame(204);
            $event = self::read($client, "/api/events/$id");
            self::assertSame([$closing, null, 'https://example.org/apply'], [$event['closing'], $event['closesOn'], $event['applicationLink']]);
        }
    }

    public function testPriorityAttendanceAndNotesAreKeptAndCanBeEmptied(): void
    {
        $client = self::signedInClient();
        $id = self::schedule($client, ['priority' => 1_000_000, 'attendance' => 0, 'notes' => str_repeat('é', 5_000)] + self::JULY);
        $event = self::read($client, "/api/events/$id");
        self::assertSame([1_000_000, 0, str_repeat('é', 5_000)], [$event['priority'], $event['attendance'], $event['notes']]);
        self::assertSame([1_000_000], array_column(self::read($client, '/api/events/unconfirmed'), 'priority'));

        $client->jsonRequest('PUT', "/api/events/$id", ['priority' => null, 'attendance' => null, 'notes' => " \n "] + self::JULY);
        self::assertResponseStatusCodeSame(204);
        $event = self::read($client, "/api/events/$id");
        self::assertSame([0, null, null], [$event['priority'], $event['attendance'], $event['notes']]);
    }

    public function testTheDayAnApplicationIsSentIsTheParisDayKeptUntilItIsToApplyAgain(): void
    {
        self::mockTime('2026-07-01 22:30:00 UTC');
        $client = self::signedInClient();
        $id = self::schedule($client, ['status' => 'applied', 'sentOn' => '2020-01-01'] + self::JULY);
        self::assertSame('2026-07-02', self::read($client, "/api/events/$id")['sentOn']);

        self::mockTime('2026-07-10 12:00:00 UTC');
        foreach (['applied', 'refused', 'applied', 'dropped', 'applied'] as $status) {
            $client->jsonRequest('PUT', "/api/events/$id", ['status' => $status, 'sentOn' => null] + self::JULY);
            self::assertResponseStatusCodeSame(204);
            self::assertSame('2026-07-02', self::read($client, "/api/events/$id")['sentOn']);
        }
        $client->jsonRequest('PUT', "/api/events/$id", ['status' => 'to_apply', 'closesOn' => null] + self::JULY);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['2026-07-02'], array_column(self::read($client, '/api/events/unconfirmed'), 'sentOn'));

        foreach (['to_apply' => null, 'applied' => '2026-07-10'] as $status => $day) {
            $client->jsonRequest('PUT', "/api/events/$id", ['status' => $status] + self::JULY);
            self::assertSame($day, self::read($client, "/api/events/$id")['sentOn']);
        }
    }

    public function testAnEventAlreadyAppliedWithoutASendingDayStaysWithoutOne(): void
    {
        $client = self::signedInClient();
        $id = self::schedule($client, ['status' => 'applied'] + self::JULY);
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE event SET sent_on = NULL');

        $client->jsonRequest('PUT', "/api/events/$id", ['status' => 'applied', 'name' => 'Renamed'] + self::JULY);

        self::assertNull(self::read($client, "/api/events/$id")['sentOn']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string|null}>
     */
    public static function refusedChanges(): iterable
    {
        yield 'negative priority' => [['priority' => -1], 'priority'];
        yield 'decimal priority' => [['priority' => 1.5], 'priority'];
        yield 'huge priority' => [['priority' => 1_000_001], 'priority'];
        yield 'negative attendance' => [['attendance' => -1], 'attendance'];
        yield 'decimal attendance' => [['attendance' => 1.5], 'attendance'];
        yield 'huge attendance' => [['attendance' => 1_000_001], 'attendance'];
        yield 'long notes' => [['notes' => str_repeat('a', 5_001)], 'notes'];
        yield 'unknown status' => [['status' => 'maybe'], 'status'];
        yield 'unknown closing' => [['closing' => 'soon'], 'closing'];
        yield 'part of a month' => [['endDate' => '2027-07-30'], null];
        yield 'two months' => [['endDate' => '2027-08-31'], null];
        yield 'closing day missing' => [['closesOn' => null], 'closesOn'];
        yield 'closing before opening' => [['opensOn' => '2026-12-21'], 'closesOn'];
        yield 'closing after the event' => [['closesOn' => '2027-08-01'], 'closesOn'];
        yield 'opening after the event' => [['opensOn' => '2027-08-01', 'closing' => 'until_event'], 'opensOn'];
        yield 'dates moved before the closing' => [['startDate' => '2026-11-01', 'endDate' => '2026-11-30'], 'closesOn'];
        yield 'script link' => [['applicationLink' => 'javascript:alert(1)'], 'applicationLink'];
        yield 'confirmed with a month' => [['status' => 'confirmed'], null];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('refusedChanges')]
    public function testARefusedChangeLeavesTheEventAsItWas(array $change, ?string $field): void
    {
        $client = self::signedInClient();
        $id = self::schedule($client, self::JULY);
        $before = self::read($client, "/api/events/$id");

        $client->jsonRequest('PUT', "/api/events/$id", $change + ['name' => 'Renamed'] + self::JULY);

        self::assertResponseStatusCodeSame(422);
        if (null !== $field) {
            self::assertSame($field, Json::string(Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations')[0] ?? [], 'propertyPath'));
        }
        self::assertSame($before, self::read($client, "/api/events/$id"));
    }

    public function testALinkHoldsAtMost2048Characters(): void
    {
        $client = self::signedInClient();
        $longest = 'https://example.org/'.str_repeat('a', 2_028);

        $id = self::schedule($client, ['applicationLink' => $longest] + self::JULY);
        self::assertSame($longest, self::read($client, "/api/events/$id")['applicationLink']);

        $client->jsonRequest('PUT', "/api/events/$id", ['applicationLink' => $longest.'a'] + self::JULY);
        self::assertResponseStatusCodeSame(422);
    }

    public function testTheColumnsOfAnEventHoldWhatItsMappingSays(): void
    {
        $client = self::signedInClient();
        self::schedule($client, self::JULY);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $columns = [];
        foreach ($entityManager->getConnection()->fetchAllAssociative("SELECT column_name, character_maximum_length, is_nullable FROM information_schema.columns WHERE table_name = 'event'") as $column) {
            $columns[Json::string($column, 'column_name')] = [$column['character_maximum_length'], 'YES' === $column['is_nullable']];
        }

        foreach ($entityManager->getClassMetadata(Event::class)->fieldMappings as $mapping) {
            if (\in_array($mapping->type, ['string', 'text', 'integer', 'date_immutable'], true)) {
                self::assertSame($columns[$mapping->columnName], [$mapping->length ?? null, $mapping->nullable ?? false], $mapping->columnName);
            }
        }
    }

    public function testTheOpeningAndTheClosingCanFallOnTheSameOrTheLastDay(): void
    {
        $client = self::signedInClient();

        self::schedule($client, ['opensOn' => '2027-07-31', 'closesOn' => '2027-07-31'] + self::JULY);
    }

    public function testOnlyConfirmedEventsCannotOverlapAndConfirmingNeedsFreeDays(): void
    {
        $client = self::signedInClient();
        $confirmed = self::schedule($client, ['name' => 'Salon', 'location' => 'Lyon', 'startDate' => '2027-07-03', 'endDate' => '2027-07-04']);
        $wanted = self::schedule($client, ['applicationLink' => 'https://example.org'] + self::JULY);
        self::schedule($client, self::JULY);
        $client->jsonRequest('POST', "/api/events/$wanted/expenses", ['label' => 'Candidature', 'amount' => 1_000]);

        $days = ['status' => 'confirmed', 'approximate' => false, 'startDate' => '2027-07-04', 'endDate' => '2027-07-05'];
        $client->jsonRequest('PUT', "/api/events/$wanted", $days + self::JULY);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('to_apply', self::read($client, "/api/events/$wanted")['status']);

        $client->jsonRequest('PUT', "/api/events/$wanted", ['startDate' => '2027-07-09', 'endDate' => '2027-07-11', 'applicationLink' => 'https://example.org'] + $days + self::JULY);
        self::assertResponseStatusCodeSame(204);
        $event = self::read($client, "/api/events/$wanted");
        self::assertSame(['confirmed', '2026-12-20', 'https://example.org', 1_000], [$event['status'], $event['closesOn'], $event['applicationLink'], $event['expensesTotal']]);
        self::assertSame([$wanted, $confirmed], array_column(self::read($client, '/api/events'), 'id'));
    }

    public function testAnUnconfirmedEventNeitherCountsNorSharesAndHasNoSalesPages(): void
    {
        $client = self::signedInClient();
        $confirmed = self::schedule($client, ['name' => 'Salon', 'location' => 'Lyon', 'startDate' => '2027-06-05', 'endDate' => '2027-06-06']);
        $wanted = self::schedule($client, self::JULY);
        $client->jsonRequest('POST', "/api/events/$confirmed/expenses", ['label' => 'Nappe', 'amount' => 900, 'sharedOverEvents' => 2]);
        $client->jsonRequest('POST', "/api/events/$wanted/expenses", ['label' => 'Candidature', 'amount' => 500, 'sharedOverEvents' => 2]);
        self::assertResponseStatusCodeSame(201);

        self::assertSame(900, self::read($client, "/api/events/$confirmed")['expensesTotal']);
        self::assertSame(500, self::read($client, "/api/events/$wanted")['expensesTotal']);
        self::assertSame([900], array_column(self::read($client, '/api/events'), 'expensesTotal'));

        foreach (['report', 'target', 'stock-sheet', 'orders-to-check'] as $page) {
            $client->jsonRequest('GET', "/api/events/$wanted/$page", server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);
            self::assertResponseStatusCodeSame(422, $page);
            self::assertStringContainsString('not confirmed', (string) $client->getResponse()->getContent());
        }

        $product = self::product($client);
        $client->jsonRequest('POST', "/api/events/$wanted/stock-checks", ['items' => [['productId' => $product, 'counted' => 1]]]);
        self::assertResponseStatusCodeSame(422);
        $order = ['placedAt' => '2027-07-10T15:30', 'lines' => [['productId' => $product, 'quantity' => 1]]];
        $client->jsonRequest('POST', '/api/orders', $order);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('POST', '/api/orders', ['eventId' => $wanted] + $order);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([], self::read($client, "/api/events/$wanted/stock-checks"));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function activities(): iterable
    {
        yield 'an order' => [false];
        yield 'a stock check' => [true];
    }

    #[DataProvider('activities')]
    public function testAnEventWithSalesOrAStockCheckStaysConfirmed(bool $counted): void
    {
        $client = self::signedInClient();
        $dates = ['name' => 'Salon', 'location' => 'Lyon', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12'];
        $id = self::schedule($client, $dates);
        $client->jsonRequest('PUT', "/api/events/$id", ['status' => 'refused'] + $dates);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('PUT', "/api/events/$id", $dates);

        $product = self::product($client);
        if ($counted) {
            $client->jsonRequest('POST', "/api/events/$id/stock-checks", ['items' => [['productId' => $product, 'counted' => 0]]]);
        } else {
            $client->jsonRequest('POST', '/api/orders', ['placedAt' => '2026-07-10T15:30', 'lines' => [['productId' => $product, 'quantity' => 1]]]);
        }
        self::assertResponseStatusCodeSame(201);

        $client->jsonRequest('PUT', "/api/events/$id", ['status' => 'applied'] + $dates);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('confirmed', self::read($client, "/api/events/$id")['status']);
    }

    private static function product(KernelBrowser $client): string
    {
        $client->jsonRequest('POST', '/api/products', ['name' => 'Sticker', 'sellingPrice' => 300, 'categoryId' => CategoriesApi::create($client)]);
        self::assertResponseStatusCodeSame(201);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    /**
     * @param array<string, mixed> $event
     */
    private static function schedule(KernelBrowser $client, array $event): string
    {
        $client->jsonRequest('POST', '/api/events', $event);
        self::assertResponseStatusCodeSame(201);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    /**
     * @return array<mixed>
     */
    private static function read(KernelBrowser $client, string $url): array
    {
        $client->jsonRequest('GET', $url);
        self::assertResponseIsSuccessful();

        return Json::decode((string) $client->getResponse()->getContent());
    }
}
