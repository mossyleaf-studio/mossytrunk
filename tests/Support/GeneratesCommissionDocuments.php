<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;

trait GeneratesCommissionDocuments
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

    private static function regenerate(KernelBrowser $client, string $id, string $issuedOn): void
    {
        $client->jsonRequest('POST', "/api/commissions/$id/documents/invoice/regenerate", ['issuedOn' => $issuedOn]);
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
