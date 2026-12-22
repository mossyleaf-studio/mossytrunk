<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

use App\Commission\Application\Document\PdfConverter;
use App\Commission\Application\Exception\ConversionFailed;
use App\Commission\Application\Exception\ConverterUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class GotenbergPdfConverter implements PdfConverter
{
    private const string WORD_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'GOTENBERG_URL')]
        private string $url,
    ) {
    }

    public function convert(string $word): string
    {
        $boundary = bin2hex(random_bytes(16));
        try {
            $response = $this->httpClient->request('POST', rtrim($this->url, '/').'/forms/libreoffice/convert', [
                'headers' => ['Content-Type' => 'multipart/form-data; boundary='.$boundary],
                'body' => "--$boundary\r\nContent-Disposition: form-data; name=\"files\"; filename=\"document.docx\"\r\nContent-Type: ".self::WORD_TYPE."\r\n\r\n".$word."\r\n--$boundary--\r\n",
                'timeout' => 15,
                'max_duration' => 20,
            ]);
            $status = $response->getStatusCode();
            $pdf = $response->getContent(false);
        } catch (TransportExceptionInterface) {
            throw new ConverterUnavailable();
        }

        return match (true) {
            200 === $status && str_starts_with($pdf, '%PDF-') => $pdf,
            503 === $status => throw new ConverterUnavailable(),
            default => throw new ConversionFailed(),
        };
    }
}
