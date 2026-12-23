<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commission\Presentation\Api;

use App\Commission\Application\Exception\ConversionFailed;
use App\Commission\Application\Exception\ConverterUnavailable;
use App\Commission\Infrastructure\Document\FakePdfConverter;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use App\Tests\Support\WordTemplateFiles;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class CommissionPdfApiTest extends WebTestCase
{
    use SignsInClient;
    use WordTemplateFiles;

    private const array SELLER = [
        'sellerName' => 'Lou Martin EI',
        'sellerAddress' => "1 rue des Arts\n59000 Lille",
        'sellerSiret' => '123 456 789 00012',
        'vatMention' => 'TVA non applicable, art. L. 223 et s. du CIBS',
        'paymentTerms' => 'Virement à 30 jours',
        'paymentDays' => 30,
        'latePenaltyRate' => '12 %',
        'firstInvoiceNumber' => 41,
    ];

    #[TestWith(['private', 1])]
    #[TestWith(['private', 30])]
    #[TestWith(['business', 1])]
    #[TestWith(['business', 30])]
    public function testAQuoteAndAnInvoiceAreGeneratedAndDownloaded(string $kind, int $lines): void
    {
        $client = self::ready();
        $id = self::commission($client, self::customer($client, $kind, 'Roux & <Fils>'), $lines);

        self::generate($client, $id, 'quote');
        self::assertResponseStatusCodeSame(204);
        self::generate($client, $id, 'invoice');
        self::assertResponseStatusCodeSame(204);

        $quote = self::download($client, "/api/commissions/$id/documents/quote");
        $invoice = self::download($client, "/api/commissions/$id/invoices/41");
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=invoice-0041-portrait.pdf');
        self::assertStringContainsString('Quote n° 0001', $quote);
        foreach (['Invoice n° 0041', 'Lou Martin EI', '59000 Lille', 'SIRET : 12345678900012', 'Roux & <Fils>', '3 place Haute', 'Portrait 1', "Portrait $lines", 'art. L. 223', 'Virement à 30 jours'] as $text) {
            self::assertStringContainsString($text, $invoice);
        }
        self::assertStringNotContainsString('${', $invoice);
        self::assertSame('business' === $kind, str_contains($invoice, '€40'));
        self::assertSame('business' === $kind, str_contains($invoice, 'FR12345678901'));
        self::assertSame([['number' => 41, 'issuedOn' => date('Y-m-d'), 'replaces' => null]], Json::array(self::commissionView($client, $id), 'invoices'));
    }

    #[TestWith(['business', "Contact : Alex Martin\nalex@example.test\n06 12 34 56 78"])]
    #[TestWith(['private', "Contact : Roux\nalex@example.test\n06 12 34 56 78"])]
    public function testAnInvoiceShowsTheContactAndTheDetailsOfALineAsBullets(string $kind, string $contact): void
    {
        $client = self::ready();
        $client->jsonRequest('POST', '/api/customers', ['kind' => $kind, 'name' => 'Roux', 'contact' => ['email' => 'alex@example.test', 'phone' => '06 12 34 56 78'], 'address' => ['street' => '3 place Haute', 'postcode' => '59000', 'city' => 'Lille'], 'business' => ['contactName' => 'Alex Martin', 'siret' => '98765432100019', 'vatNumber' => 'FR12345678901']]);
        $customer = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('POST', '/api/commissions', ['customerId' => $customer, 'title' => 'Portrait', 'date' => '2026-03-02', 'lines' => [['name' => 'Portrait', 'details' => "Fond forêt\n\n - Vernis <mat>\n• Cadre", 'quantity' => 1, 'unitPrice' => 100]]]);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        self::generate($client, $id, 'invoice');

        $invoice = self::download($client, "/api/commissions/$id/invoices/41");
        self::assertStringContainsString("Portrait\n• Fond forêt\n• Vernis <mat>\n• Cadre\n", $invoice);
        self::assertStringContainsString($contact, $invoice);
    }

    public function testAReplacementNamesTheInvoiceItReplacesAndBothStayUnchanged(): void
    {
        $client = self::ready();
        $customer = self::customer($client, 'private', 'Camille Roux');
        $id = self::commission($client, $customer);
        self::generate($client, $id, 'invoice');
        $first = self::download($client, "/api/commissions/$id/invoices/41");

        $client->jsonRequest('PUT', "/api/customers/$customer", ['kind' => 'private', 'name' => 'Noa Bernard', 'address' => ['street' => '9 rue Neuve', 'postcode' => '75001', 'city' => 'Paris']]);
        $client->jsonRequest('PUT', '/api/document-settings', [...self::SELLER, 'sellerName' => 'Autre Nom EI']);
        self::upload($client, 'invoice', self::templateReplacing('${seller.name}', 'Nouveau ${seller.name}'));
        self::generate($client, $id, 'invoice');

        self::assertSame($first, self::download($client, "/api/commissions/$id/invoices/41"));
        self::assertStringContainsString('Cancels and replaces invoice no. 0041', self::download($client, "/api/commissions/$id/invoices/42"));
        self::assertSame([41, 42], array_column(Json::array(self::commissionView($client, $id), 'invoices'), 'number'));
    }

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

    public function testAnIssuedInvoiceCanNeitherBeReplacedRemovedNorLost(): void
    {
        $client = self::ready();
        $id = self::commission($client, self::customer($client, 'private', 'Camille Roux'));
        self::generate($client, $id, 'invoice');
        $issued = self::download($client, "/api/commissions/$id/invoices/41");

        $client->jsonRequest('DELETE', "/api/commissions/$id/documents/invoice");
        self::assertResponseStatusCodeSame(404);
        self::attach($client, $id, '%PDF-1.7 credit note');
        self::assertSame('%PDF-1.7 credit note', self::download($client, "/api/commissions/$id/documents/invoice"));
        self::assertSame($issued, self::download($client, "/api/commissions/$id/invoices/41"));

        $client->jsonRequest('DELETE', "/api/commissions/$id");
        self::assertRefused($client, 'This commission has an issued invoice: it cannot be deleted.');

        $client->jsonRequest('POST', "/api/commissions/$id/payment", ['paidOn' => date('Y-m-d')]);
        self::generate($client, $id, 'invoice');
        self::assertRefused($client, 'This commission is paid: its invoice cannot be replaced. A paid invoice is corrected by a credit note.');

        $client->jsonRequest('PUT', '/api/document-settings', [...self::SELLER, 'firstInvoiceNumber' => 1]);
        self::assertRefused($client, 'An invoice has been issued: the first number can no longer change.');
    }

    public function testAFailedGenerationLeavesNoGapAndSaysTheConverterIsUnavailable(): void
    {
        $client = self::ready();
        $client->disableReboot();
        $converter = self::getContainer()->get(FakePdfConverter::class);
        $id = self::commission($client, self::customer($client, 'private', 'Camille Roux'));

        foreach ([[new ConverterUnavailable(), 'The PDF converter is unavailable: try again later.'], [new ConversionFailed(), 'The PDF converter could not read this document.']] as [$failure, $detail]) {
            $converter->failure = $failure;
            self::generate($client, $id, 'invoice');
            self::assertRefused($client, $detail);
        }
        $converter->failure = null;
        self::generate($client, $id, 'invoice');

        self::assertSame([41], array_column(Json::array(self::commissionView($client, $id), 'invoices'), 'number'));
    }

    public function testAMissingDetailOrTemplateBlocksTheGenerationAndIsNamed(): void
    {
        $client = self::signedInClient();
        $customer = self::customer($client, 'business', 'Atelier', ['siret' => '']);
        $id = self::commission($client, $customer);

        self::generate($client, $id, 'invoice');
        self::assertRefused($client, 'Your name is missing: fill it in under Settings › Quotes and invoices.');

        $client->jsonRequest('PUT', '/api/document-settings', self::SELLER);
        self::generate($client, $id, 'invoice');
        self::assertRefused($client, 'The customer’s SIRET is missing: fill it in under Commissions › Customers.');

        self::generate($client, $id, 'quote');
        self::assertRefused($client, 'No quote template yet: add one under Settings › Quotes and invoices.');
    }

    public function testTheSettingsAreReadBackAndTheQuoteIsGeneratedAgainInPlace(): void
    {
        $client = self::ready();
        $client->jsonRequest('GET', '/api/document-settings');
        $settings = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame('12345678900012', Json::at($settings, 'sellerSiret'));
        self::assertSame(['quote' => true, 'invoice' => true], Json::at($settings, 'templates'));
        self::assertFalse(Json::at($settings, 'invoiceIssued'));

        $id = self::commission($client, self::customer($client, 'private', 'Camille Roux'));
        self::attach($client, $id, '%PDF-1.7 scanned', 'quote');
        self::generate($client, $id, 'quote');
        self::generate($client, $id, 'quote');

        self::assertStringContainsString('Quote n° 0002', self::download($client, "/api/commissions/$id/documents/quote"));
        self::assertSame(['quote'], Json::array(self::commissionView($client, $id), 'documents'));
    }

    private static function ready(): KernelBrowser
    {
        $client = self::signedInClient();
        $client->jsonRequest('PUT', '/api/document-settings', self::SELLER);
        self::assertResponseStatusCodeSame(204);
        foreach (['quote', 'invoice'] as $kind) {
            self::upload($client, $kind, self::exampleTemplate());
            self::assertResponseStatusCodeSame(204);
        }

        return $client;
    }

    /**
     * @param array<string, string> $overrides
     */
    private static function customer(KernelBrowser $client, string $kind, string $name, array $overrides = []): string
    {
        $business = 'business' === $kind ? [...['siret' => '98765432100019', 'vatNumber' => 'FR12345678901'], ...$overrides] : [];
        $client->jsonRequest('POST', '/api/customers', ['kind' => $kind, 'name' => $name, 'address' => ['street' => '3 place Haute', 'postcode' => '59000', 'city' => 'Lille'], 'business' => $business]);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    private static function commission(KernelBrowser $client, string $customer, int $lines = 1): string
    {
        $client->jsonRequest('POST', '/api/commissions', ['customerId' => $customer, 'title' => 'Portrait', 'date' => '2026-03-02', 'lines' => array_map(static fn (int $line): array => ['name' => "Portrait $line", 'quantity' => 1, 'unitPrice' => 100], range(1, $lines))]);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    /**
     * @param array<string, string> $body
     */
    private static function generate(KernelBrowser $client, string $id, string $kind, array $body = []): void
    {
        $client->jsonRequest('POST', "/api/commissions/$id/documents/$kind/generate", $body);
    }

    private static function download(KernelBrowser $client, string $url): string
    {
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return (string) $client->getResponse()->getContent();
    }

    private static function upload(KernelBrowser $client, string $kind, string $content): void
    {
        self::send($client, "/api/document-templates/$kind", $content);
    }

    private static function attach(KernelBrowser $client, string $id, string $content, string $kind = 'invoice'): void
    {
        self::send($client, "/api/commissions/$id/documents/$kind", $content);
        self::assertResponseStatusCodeSame(204);
    }

    private static function send(KernelBrowser $client, string $url, string $content): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'file');
        file_put_contents($path, $content);
        $client->request('POST', $url, files: ['file' => new UploadedFile($path, 'file', test: true)]);
    }

    /**
     * @return array<mixed>
     */
    private static function commissionView(KernelBrowser $client, string $id): array
    {
        $client->jsonRequest('GET', "/api/commissions/$id");

        return Json::decode((string) $client->getResponse()->getContent());
    }

    private static function assertRefused(KernelBrowser $client, string $detail): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame($detail, Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }
}
