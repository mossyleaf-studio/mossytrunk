<?php

declare(strict_types=1);

namespace App\Tests\Functional\Event\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EventCalendarApiTest extends WebTestCase
{
    use SignsInClient;

    public function testTheCalendarReadsEveryEventButTheRefusedAndDroppedOnesWithItsApplications(): void
    {
        $client = self::signedInClient();
        foreach (['to_apply', 'applied', 'confirmed', 'refused', 'dropped'] as $index => $status) {
            $day = sprintf('2027-07-%02d', $index + 1);
            $client->jsonRequest('POST', '/api/events', ['name' => $status, 'location' => 'Lyon', 'startDate' => $day, 'endDate' => $day, 'status' => $status, 'closing' => 'day', 'closesOn' => '2026-12-20']);
            self::assertResponseStatusCodeSame(201);
        }

        $client->request('GET', '/api/events/calendar');

        self::assertResponseIsSuccessful();
        $events = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame(['to_apply', 'applied', 'confirmed'], array_column($events, 'name'));
        self::assertSame(array_fill(0, 3, '2026-12-20'), array_column($events, 'closesOn'));
    }
}
