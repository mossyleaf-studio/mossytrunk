<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commission\Presentation\Api;

use App\Tests\Support\GeneratesCommissionDocuments;
use App\Tests\Support\Json;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CommissionDocumentDateApiTest extends WebTestCase
{
    use GeneratesCommissionDocuments;

    public function testAQuoteCarriesTheChosenDate(): void
    {
        $client = self::ready();
        $id = self::commission($client, self::customer($client, 'private', 'Camille Roux'));

        self::generate($client, $id, 'quote', ['issuedOn' => '2026-03-13']);

        self::assertStringContainsString('13.03.2026', self::download($client, "/api/commissions/$id/documents/quote"));
    }

    public function testAnInvoiceCarriesTheChosenDateAndTheNextOneIsNotDatedEarlier(): void
    {
        $client = self::ready();
        $customer = self::customer($client, 'private', 'Camille Roux');
        $first = self::commission($client, $customer);
        $second = self::commission($client, $customer);

        self::generate($client, $first, 'invoice', ['issuedOn' => '2026-03-13']);
        self::assertResponseStatusCodeSame(204);
        self::assertStringContainsString('13.03.2026', self::download($client, "/api/commissions/$first/invoices/41"));
        self::assertSame([['number' => 41, 'issuedOn' => '2026-03-13', 'replaces' => null]], Json::array(self::commissionView($client, $first), 'invoices'));

        self::generate($client, $second, 'invoice', ['issuedOn' => '2026-03-12']);
        self::assertRefused($client, 'The last invoice is dated 3/13/26: this one cannot be dated earlier.');
        self::generate($client, $second, 'invoice', ['issuedOn' => date('Y-m-d', strtotime('+2 days'))]);
        self::assertRefused($client, 'The invoice date cannot be in the future.');
        self::generate($client, $second, 'invoice', ['issuedOn' => '13/03/2026']);
        self::assertResponseStatusCodeSame(422);
        self::generate($client, $second, 'invoice', ['issuedOn' => '2026-03-13']);
        self::assertSame([42], array_column(Json::array(self::commissionView($client, $second), 'invoices'), 'number'));
    }

    public function testAnInvoiceIsRegeneratedUnderItsNumberEvenOncePaid(): void
    {
        $client = self::ready();
        $customer = self::customer($client, 'private', 'Camille Roux');
        $id = self::commission($client, $customer);
        $next = self::commission($client, $customer);
        self::regenerate($client, $id, '2026-03-13');
        self::assertResponseStatusCodeSame(404);
        self::generate($client, $id, 'invoice', ['issuedOn' => '2026-03-13']);
        self::generate($client, $id, 'invoice', ['issuedOn' => '2026-03-14']);
        self::generate($client, $next, 'invoice', ['issuedOn' => '2026-03-16']);
        $first = self::download($client, "/api/commissions/$id/invoices/41");
        $client->jsonRequest('POST', "/api/commissions/$id/payment", ['paidOn' => '2026-03-20']);
        $client->jsonRequest('PUT', '/api/document-settings', [...self::SELLER, 'sellerName' => 'Autre Nom EI']);

        self::regenerate($client, $id, '2026-03-15');

        self::assertResponseStatusCodeSame(204);
        $invoice = self::download($client, "/api/commissions/$id/invoices/42");
        foreach (['Autre Nom EI', '15.03.2026', 'Cancels and replaces invoice no. 0041'] as $text) {
            self::assertStringContainsString($text, $invoice);
        }
        self::assertSame($first, self::download($client, "/api/commissions/$id/invoices/41"));
        self::assertSame([['number' => 41, 'issuedOn' => '2026-03-13', 'replaces' => null], ['number' => 42, 'issuedOn' => '2026-03-15', 'replaces' => 41]], Json::array(self::commissionView($client, $id), 'invoices'));
        self::regenerate($client, $id, '2026-03-12');
        self::assertRefused($client, 'The last invoice is dated 3/13/26: this one cannot be dated earlier.');
        self::regenerate($client, $id, '2026-03-17');
        self::assertRefused($client, 'The next invoice is dated 3/16/26: this one cannot be dated later.');
        self::generate($client, $next, 'invoice', ['issuedOn' => '2026-03-16']);
        self::assertSame([43, 44], array_column(Json::array(self::commissionView($client, $next), 'invoices'), 'number'));
    }
}
