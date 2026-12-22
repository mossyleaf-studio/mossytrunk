<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commission\Presentation\Api;

use App\Shared\Presentation\Api\UploadLimit;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class CommissionDocumentApiTest extends WebTestCase
{
    use SignsInClient;

    #[TestWith(['quote'])]
    #[TestWith(['invoice'])]
    public function testADocumentIsAttachedDownloadedReplacedAndRemoved(string $kind): void
    {
        $client = self::signedInClient();
        $id = self::commission($client);
        $url = "/api/commissions/$id/documents/$kind";

        self::upload($client, $url, '%PDF-1.7 first');
        self::assertResponseStatusCodeSame(204);
        self::assertSame([$kind], self::documents($client, $id));

        self::upload($client, $url, '%PDF-1.7 second');
        self::assertResponseStatusCodeSame(204);
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSame('%PDF-1.7 second', $client->getResponse()->getContent());
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', "attachment; filename=$kind-portrait-d-ete.pdf");

        $client->jsonRequest('DELETE', $url);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], self::documents($client, $id));
        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
        $client->jsonRequest('DELETE', $url);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAFileThatIsNotAPdfIsRefused(): void
    {
        $client = self::signedInClient();
        $id = self::commission($client);

        self::upload($client, "/api/commissions/$id/documents/quote", 'PK not a pdf');
        self::assertRefused($client, 'Only a PDF file can be attached.');

        $client->request('POST', "/api/commissions/$id/documents/quote");
        self::assertRefused($client, 'Only a PDF file can be attached.');
        self::assertSame([], self::documents($client, $id));
    }

    public function testAFileAboveTheLimitIsRefusedAndOneAtTheLimitKept(): void
    {
        $client = self::signedInClient();
        $id = self::commission($client);
        $url = "/api/commissions/$id/documents/invoice";
        $full = str_pad('%PDF-1.7', UploadLimit::MAX_BYTES, '0');

        self::upload($client, $url, $full.'0');
        self::assertRefused($client, 'The file is too large: at most 5 MB.');

        $client->request('POST', $url, server: ['CONTENT_LENGTH' => (string) (UploadLimit::MAX_BYTES * 2)]);
        self::assertRefused($client, 'The file is too large: at most 5 MB.');

        self::upload($client, $url, $full);
        self::assertResponseStatusCodeSame(204);
        $client->request('GET', $url);
        self::assertSame($full, $client->getResponse()->getContent());
    }

    public function testDeletingACommissionTakesItsDocumentsWithIt(): void
    {
        $client = self::signedInClient();
        $id = self::commission($client);
        self::upload($client, "/api/commissions/$id/documents/quote", '%PDF-1.7');

        $client->jsonRequest('DELETE', "/api/commissions/$id");

        self::assertResponseStatusCodeSame(204);
    }

    private static function commission(KernelBrowser $client): string
    {
        $client->jsonRequest('POST', '/api/customers', ['kind' => 'private', 'name' => 'Camille Roux']);
        $customer = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('POST', '/api/commissions', ['customerId' => $customer, 'title' => 'Portrait d’été', 'date' => '2026-03-02', 'lines' => [['name' => 'Portrait', 'quantity' => 1, 'unitPrice' => 4_500]]]);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    private static function upload(KernelBrowser $client, string $url, string $content): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'document');
        file_put_contents($path, $content);
        $client->request('POST', $url, files: ['file' => new UploadedFile($path, 'scan.pdf', 'application/pdf', test: true)]);
    }

    /**
     * @return array<mixed>
     */
    private static function documents(KernelBrowser $client, string $id): array
    {
        $client->jsonRequest('GET', "/api/commissions/$id");

        return Json::array(Json::decode((string) $client->getResponse()->getContent()), 'documents');
    }

    private static function assertRefused(KernelBrowser $client, string $detail): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame($detail, Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }
}
