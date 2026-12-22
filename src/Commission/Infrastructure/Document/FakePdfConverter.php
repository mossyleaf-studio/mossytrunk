<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

use App\Commission\Application\Document\PdfConverter;
use Symfony\Contracts\Service\ResetInterface;

final class FakePdfConverter implements PdfConverter, ResetInterface
{
    public ?\DomainException $failure = null;

    public function reset(): void
    {
        $this->failure = null;
    }

    public function convert(string $word): string
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }
        $xml = DocxArchive::unpack($word)['word/document.xml'] ?? '';

        return "%PDF-1.7\n".html_entity_decode(strip_tags(str_replace(['<w:br/>', '</w:p>'], "\n", $xml)), \ENT_XML1 | \ENT_QUOTES);
    }
}
