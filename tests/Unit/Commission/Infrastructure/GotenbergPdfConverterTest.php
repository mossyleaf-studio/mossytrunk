<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Infrastructure;

use App\Commission\Application\Exception\ConversionFailed;
use App\Commission\Application\Exception\ConverterUnavailable;
use App\Commission\Infrastructure\Document\GotenbergPdfConverter;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GotenbergPdfConverterTest extends TestCase
{
    public function testTheDocumentIsPostedAndThePdfReturned(): void
    {
        $response = new MockResponse('%PDF-1.7 done');

        $pdf = (new GotenbergPdfConverter(new MockHttpClient($response), 'http://gotenberg:3000/'))->convert('PK word');

        self::assertSame('%PDF-1.7 done', $pdf);
        self::assertSame('http://gotenberg:3000/forms/libreoffice/convert', $response->getRequestUrl());
        $body = $response->getRequestOptions()['body'];
        self::assertIsString($body);
        self::assertStringContainsString('filename="document.docx"', $body);
        self::assertStringContainsString('PK word', $body);
    }

    /**
     * @param class-string<\Throwable> $expected
     */
    #[TestWith([503, '', ConverterUnavailable::class])]
    #[TestWith([422, '', ConversionFailed::class])]
    #[TestWith([200, 'not a pdf', ConversionFailed::class])]
    public function testARefusalIsNamed(int $status, string $body, string $expected): void
    {
        $this->expectException($expected);

        (new GotenbergPdfConverter(new MockHttpClient(new MockResponse($body, ['http_code' => $status])), 'http://gotenberg:3000'))->convert('PK');
    }

    public function testAnUnreachableConverterIsUnavailable(): void
    {
        $this->expectException(ConverterUnavailable::class);

        (new GotenbergPdfConverter(new MockHttpClient(new MockResponse('', ['error' => 'Could not resolve host'])), 'http://gotenberg:3000'))->convert('PK');
    }
}
