<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commission\Presentation\Api;

use App\Tests\Support\GeneratesCommissionDocuments;
use App\Tests\Support\Json;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class QuoteNumberingApiTest extends WebTestCase
{
    use GeneratesCommissionDocuments;

    public function testAGeneratedQuoteIsReadBackWithTheNumberAndTheDayOfItsPdf(): void
    {
        $client = self::ready();
        $id = self::commission($client, self::customer($client, 'private', 'Camille Roux'));
        self::assertNull(self::quote($client, $id));

        self::generate($client, $id, 'quote', ['issuedOn' => '2026-03-12']);

        self::assertSame(['number' => 1, 'issuedOn' => '2026-03-12'], self::quote($client, $id));
        $pdf = self::download($client, "/api/commissions/$id/documents/quote");
        self::assertStringContainsString('Quote n° 0001', $pdf);
        self::assertStringContainsString('12.03.2026', $pdf);
    }

    public function testARemovedQuoteFreesItsNumberAndTheOthersKeepTheirs(): void
    {
        $client = self::ready();
        $customer = self::customer($client, 'private', 'Camille Roux');
        $first = self::commission($client, $customer);
        $second = self::commission($client, $customer);
        $third = self::commission($client, $customer);

        self::assertSame(1, self::numberOfNewQuote($client, $first));
        self::removeQuote($client, $first);
        self::assertSame(1, self::numberOfNewQuote($client, $first));

        self::assertSame(2, self::numberOfNewQuote($client, $second));
        self::removeQuote($client, $second);
        self::assertSame(2, self::numberOfNewQuote($client, $third));

        self::removeQuote($client, $first);
        self::assertSame(3, self::numberOfNewQuote($client, $second));
    }

    public function testADeletedCommissionFreesTheNumberOfItsQuote(): void
    {
        $client = self::ready();
        $customer = self::customer($client, 'private', 'Camille Roux');
        $kept = self::commission($client, $customer);
        $deleted = self::commission($client, $customer);
        self::numberOfNewQuote($client, $kept);
        self::numberOfNewQuote($client, $deleted);

        $client->jsonRequest('DELETE', "/api/commissions/$deleted");
        self::assertResponseStatusCodeSame(204);

        self::assertSame(2, self::numberOfNewQuote($client, self::commission($client, $customer)));
    }

    private static function numberOfNewQuote(KernelBrowser $client, string $id): int
    {
        self::generate($client, $id, 'quote');
        self::assertResponseStatusCodeSame(204);

        return Json::int(self::quote($client, $id) ?? [], 'number');
    }

    private static function removeQuote(KernelBrowser $client, string $id): void
    {
        $client->jsonRequest('DELETE', "/api/commissions/$id/documents/quote");
        self::assertResponseStatusCodeSame(204);
    }

    /**
     * @return array<mixed>|null
     */
    private static function quote(KernelBrowser $client, string $id): ?array
    {
        $view = self::commissionView($client, $id);
        self::assertArrayHasKey('quote', $view);

        return null === $view['quote'] ? null : Json::array($view, 'quote');
    }
}
