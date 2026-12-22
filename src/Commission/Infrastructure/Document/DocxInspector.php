<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

use App\Commission\Application\Document\TemplateInspector;
use App\Commission\Application\Exception\TemplateNotWord;
use App\Commission\Application\Exception\TemplateWithDoctype;
use App\Commission\Application\Exception\TemplateWithMacros;

final readonly class DocxInspector implements TemplateInspector
{
    public function __construct(private ServerFonts $fonts)
    {
    }

    public function assertSafe(string $template): void
    {
        $entries = DocxArchive::unpack($template);
        if (!isset($entries['[Content_Types].xml']) || [] === preg_grep('#^word/document\d*\.xml$#', array_keys($entries))) {
            throw new TemplateNotWord();
        }
        foreach ($entries as $name => $data) {
            self::assertNoMacro($name, $data);
            self::assertPlainXml($name, $data);
        }
    }

    public function missingFonts(string $template): array
    {
        $entries = DocxArchive::unpack($template);

        return $this->fonts->missing(DocxFonts::used($entries), DocxFonts::embedded($entries));
    }

    private static function assertNoMacro(string $name, string $data): void
    {
        if (str_contains(strtolower($name), 'vbaproject') || ('[Content_Types].xml' === $name && str_contains($data, 'macroEnabled'))) {
            throw new TemplateWithMacros();
        }
    }

    private static function assertPlainXml(string $name, string $data): void
    {
        if (1 !== preg_match('/\.(xml|rels)$/i', $name)) {
            return;
        }
        if (str_contains($data, "\0") || 1 === preg_match('/<\?xml[^>]*encoding=["\'](?!utf-8["\'])/i', $data)) {
            throw new TemplateNotWord();
        }
        if (false !== stripos($data, '<!DOCTYPE')) {
            throw new TemplateWithDoctype();
        }
    }
}
