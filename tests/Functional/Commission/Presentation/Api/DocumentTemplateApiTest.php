<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commission\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use App\Tests\Support\WordTemplateFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class DocumentTemplateApiTest extends WebTestCase
{
    use SignsInClient;
    use WordTemplateFiles;

    /**
     * @return iterable<string, array{\Closure(): string, string}>
     */
    public static function refused(): iterable
    {
        yield 'a PDF renamed' => [static fn (): string => '%PDF-1.7', 'This file is not a Word document (.docx).'];
        yield 'nothing' => [static fn (): string => '', 'This file is not a Word document (.docx).'];
        yield 'macros' => [static fn (): string => self::templateWith(['word/vbaProject.bin' => 'x']), 'A Word document with macros is refused.'];
        yield '300 MB unpacked' => [static fn (): string => self::templateUnpackingTo(300), 'This document is too large once unpacked.'];
        yield 'external entity' => [static fn (): string => self::templateReplacing('<w:document ', '<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><w:document '), 'This document contains a document type declaration: it is refused.'];
        yield 'UTF-16' => [static fn (): string => self::templateWith(['word/styles.xml' => (string) mb_convert_encoding('<!DOCTYPE x>', 'UTF-16')]), 'This file is not a Word document (.docx).'];
        yield 'unknown placeholder' => [static fn (): string => self::templateReplacing('${seller.name}', '${seller.nickname}'), 'The placeholder “seller.nickname” does not exist.'];
        yield 'no number' => [static fn (): string => self::templateReplacing('${document.number}', ''), 'The template lacks the placeholder “document.number”.'];
        yield 'line after the table' => [static fn (): string => self::templateWithLinesAfterTheTable(), 'The placeholder “line.name” must be in a table row.'];
        yield 'line total outside the repeated row' => [static fn (): string => self::templateReplacing('<w:tbl>', '<w:p><w:r><w:t>${line.total}</w:t></w:r></w:p><w:tbl>'), 'The placeholder “line.total” is in the wrong place: “line.…” placeholders go in the table row holding “line.name”, the others outside it.'];
        yield 'total in the repeated row' => [static fn (): string => self::templateReplacing('${line.total}', '${line.total} ${total}'), 'The placeholder “total” is in the wrong place: “line.…” placeholders go in the table row holding “line.name”, the others outside it.'];
        yield 'no total' => [static fn (): string => self::templateReplacing('${total}', ''), 'The template lacks the placeholder “total”.'];
        yield 'no penalties' => [static fn (): string => self::templateReplacing('${payment.latePenalties}', ''), 'The template lacks the placeholder “payment.latePenalties”.'];
        yield 'no business identifiers' => [static fn (): string => self::templateReplacing('${customer.identifiers}', '${customer.siret}'), 'The template lacks the placeholder “customer.identifiers”.'];
        yield 'line outside a table' => [static fn (): string => self::templateReplacing('<w:tbl>', '<w:p><w:r><w:t>${line.name}</w:t></w:r></w:p><w:tbl>'), 'The placeholder “line.name” must be in a table row.'];
    }

    /**
     * @param \Closure(): string $template
     */
    #[DataProvider('refused')]
    public function testAnUnusableFileIsRefused(\Closure $template, string $detail): void
    {
        $client = self::signedInClient();

        self::upload($client, 'invoice', $template());

        self::assertResponseStatusCodeSame(422);
        self::assertSame($detail, Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }

    public function testAnInvoiceMayNameTheSiretAndVatNumberApart(): void
    {
        $client = self::signedInClient();

        self::upload($client, 'invoice', self::templateReplacing('${customer.identifiers}', '${customer.siret} ${customer.vatNumber}'));

        self::assertResponseStatusCodeSame(204);
    }

    public function testTheMainPartMayHaveANumberedName(): void
    {
        $client = self::signedInClient();

        self::upload($client, 'invoice', self::templateWithMainPart('word/document2.xml', 'Brush Script MT'));
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/document-templates/invoice/preview');

        self::assertSame(['Brush Script MT'], Json::at(Json::decode((string) $client->getResponse()->getContent()), 'missingFonts'));
    }

    public function testThePreviewIsFilledWithSampleDataAndNamesTheFontsTheServerLacks(): void
    {
        $client = self::signedInClient();
        self::upload($client, 'invoice', self::templateReplacing('w:ascii="Arial"', 'w:ascii="Brush Script MT"', 'word/styles.xml'));
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', '/api/document-templates/invoice/preview');

        $preview = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame(['Brush Script MT'], Json::at($preview, 'missingFonts'));
        self::assertStringContainsString('Cancels and replaces invoice no. 11', (string) base64_decode(Json::string($preview, 'pdf'), true));
    }

    public function testThereIsNoPreviewWithoutATemplate(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('GET', '/api/document-templates/quote/preview');

        self::assertResponseStatusCodeSame(422);
    }

    #[TestWith(['fr', 'modele-exemple.docx'])]
    #[TestWith(['en', 'example-template.docx'])]
    public function testTheExampleTemplateIsDownloadedAndAccepted(string $locale, string $name): void
    {
        $client = self::signedInClient();
        $client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('locale', $locale));

        $client->request('GET', '/api/document-template-example');

        self::assertResponseHeaderSame('Content-Disposition', "attachment; filename=$name");
        self::upload($client, 'invoice', self::exampleTemplate($locale));
        self::assertResponseStatusCodeSame(204);
    }

    private static function upload(KernelBrowser $client, string $kind, string $content): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'file');
        file_put_contents($path, $content);
        $client->request('POST', "/api/document-templates/$kind", files: ['file' => new UploadedFile($path, 'file.docx', test: true)]);
    }
}
